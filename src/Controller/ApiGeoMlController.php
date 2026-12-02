<?php

namespace App\Controller;

use App\Entity\City;
use App\Repository\CityRepository;
use App\Repository\VehicleRepository;
use App\Service\MlPredictionClient;
use App\Service\NominatimService;
use App\Service\OsrmService;
use App\Service\TripManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
class ApiGeoMlController extends AbstractController
{
    #[Route('/cities/geocode', name: 'api_city_geocode', methods: ['GET'])]
    public function geocode(
        Request $request,
        CityRepository $cityRepository,
        NominatimService $nominatimService,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $query = trim((string) $request->query->get('q', ''));
        $region = trim((string) $request->query->get('region', 'Maroc'));
        $save = $request->query->getBoolean('save', false);

        if (mb_strlen($query) < 2) {
            return $this->json(['error' => 'Requête trop courte.'], 400);
        }

        $existing = $cityRepository->findOneBy(['name' => $query]);
        if ($existing !== null) {
            return $this->json([
                'id' => $existing->getId(),
                'name' => $existing->getName(),
                'region' => $existing->getRegion(),
                'latitude' => $existing->getLatitude(),
                'longitude' => $existing->getLongitude(),
                'display_name' => $existing->getNominatimDisplayName() ?? $existing->getName(),
                'source' => 'database_cache',
            ]);
        }

        $geo = $nominatimService->geocodeCity($query);
        if ($geo === null) {
            return $this->json(['error' => 'Ville introuvable via Nominatim.'], 404);
        }

        $cityId = null;
        if ($save && $this->getUser() !== null) {
            $city = (new City())
                ->setName($query)
                ->setRegion($region ?: 'Maroc')
                ->setLatitude($geo['latitude'])
                ->setLongitude($geo['longitude'])
                ->setNominatimDisplayName($geo['display_name']);
            $entityManager->persist($city);
            $entityManager->flush();
            $cityId = $city->getId();
        }

        return $this->json([
            'id' => $cityId,
            'name' => $query,
            'region' => $region,
            'latitude' => $geo['latitude'],
            'longitude' => $geo['longitude'],
            'display_name' => $geo['display_name'],
            'source' => $geo['source'],
        ]);
    }

    #[Route('/route-preview', name: 'api_route_preview', methods: ['POST'])]
    public function routePreview(
        Request $request,
        CityRepository $cityRepository,
        VehicleRepository $vehicleRepository,
        OsrmService $osrmService,
        TripManager $tripManager,
        MlPredictionClient $mlClient,
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Payload JSON invalide.'], 400);
        }

        $cityIds = array_values(array_filter(array_map('intval', (array) ($data['city_ids'] ?? []))));
        if (count($cityIds) < 2) {
            return $this->json(['error' => 'Sélectionnez au moins une ville de départ et d’arrivée.'], 400);
        }

        $cities = [];
        foreach ($cityIds as $cid) {
            $city = $cityRepository->find($cid);
            if ($city === null) {
                return $this->json(['error' => sprintf('Ville #%d introuvable.', $cid)], 404);
            }
            $cities[] = $city;
        }

        $route = $osrmService->calculateRoute($cities);
        $seats = max(1, (int) ($data['seats'] ?? 3));
        $vehicleId = (int) ($data['vehicle_id'] ?? 0);
        $vehicle = $vehicleId > 0 ? $vehicleRepository->find($vehicleId) : null;

        try {
            $departureAt = new \DateTimeImmutable((string) ($data['departure_at'] ?? '+1 day 08:00'));
        } catch (\Throwable) {
            $departureAt = new \DateTimeImmutable('+1 day 08:00');
        }

        $origin = $cities[0];
        $dest = $cities[array_key_last($cities)];

        $mlPrice = $mlClient->suggestPrice(
            $origin->getName(),
            $dest->getName(),
            $route['total_distance_km'],
            $route['total_duration_minutes'],
            $seats,
            $vehicle?->getFuelType() ?? 'diesel',
            $vehicle?->getComfortLevel() ?? 'confort',
            $departureAt
        );

        $pricing = $tripManager->computeSuggestedPrice(
            $route['total_distance_km'],
            $seats,
            $mlPrice['suggested_price_mad'] ?? null
        );

        $demand = $mlClient->predictDemand(
            $origin->getName(),
            $dest->getName(),
            $departureAt,
            $route['total_distance_km']
        );

        // Construire les étapes cumulées avec prix suggérés proportionnels à la distance
        $stopsPreview = [];
        $cumDist = 0.0;
        $cumMins = 0;
        $totalDist = max(1.0, $route['total_distance_km']);

        foreach ($cities as $idx => $city) {
            if ($idx > 0) {
                $cumDist += $route['leg_distances_km'][$idx - 1] ?? 0.0;
                $cumMins += $route['leg_durations_minutes'][$idx - 1] ?? 0;
            }
            $suggestedStopPrice = $idx === 0 ? 0.0 : round(($cumDist / $totalDist) * $pricing['suggested_total'] / 5) * 5;
            if ($idx > 0 && $suggestedStopPrice <= 0) {
                $suggestedStopPrice = 15.0;
            }

            $stopsPreview[] = [
                'order' => $idx,
                'city_id' => $city->getId(),
                'city_name' => $city->getName(),
                'lat' => $city->getLatitude(),
                'lon' => $city->getLongitude(),
                'distance_from_start_km' => round($cumDist, 1),
                'offset_minutes' => $cumMins,
                'arrival_time' => $departureAt->modify(sprintf('+%d minutes', $cumMins))->format('H:i'),
                'suggested_price_from_start' => $suggestedStopPrice,
            ];
        }

        return $this->json([
            'route' => $route,
            'pricing' => $pricing,
            'ml_price' => $mlPrice,
            'demand' => $demand,
            'stops' => $stopsPreview,
        ]);
    }
}
