<?php

namespace App\Service;

use App\Entity\City;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class OsrmService
{
    private const BASE_URL = 'https://router.project-osrm.org/route/v1/driving/';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    /**
     * Calcule l'itinéraire routier réel entre plusieurs villes ordonnées via OSRM.
     * En cas d'indisponibilité réseau, bascule proprement sur Haversine * 1.22 (facteur routier).
     *
     * @param list<City> $cities
     *
     * @return array{
     *     total_distance_km: float,
     *     total_duration_minutes: int,
     *     leg_distances_km: list<float>,
     *     leg_durations_minutes: list<int>,
     *     geometry: list<array{0: float, 1: float}>,
     *     source: string
     * }
     */
    public function calculateRoute(array $cities): array
    {
        if (count($cities) < 2) {
            return [
                'total_distance_km' => 0.0,
                'total_duration_minutes' => 0,
                'leg_distances_km' => [],
                'leg_durations_minutes' => [],
                'geometry' => [],
                'source' => 'none',
            ];
        }

        $coords = array_map(
            static fn (City $c): string => sprintf('%F,%F', $c->getLongitude(), $c->getLatitude()),
            $cities
        );

        try {
            $url = self::BASE_URL . implode(';', $coords);
            $response = $this->httpClient->request('GET', $url, [
                'query' => [
                    'overview' => 'full',
                    'geometries' => 'geojson',
                    'steps' => 'false',
                ],
                'headers' => [
                    'User-Agent' => 'SafarShare-Covoiturage-PFE/1.0',
                    'Accept' => 'application/json',
                ],
                'timeout' => 6.0,
            ]);

            if ($response->getStatusCode() === 200) {
                $payload = $response->toArray(false);
                if (($payload['code'] ?? '') === 'Ok' && !empty($payload['routes'][0])) {
                    $route = $payload['routes'][0];
                    $legDistances = [];
                    $legDurations = [];

                    foreach ($route['legs'] ?? [] as $leg) {
                        $legDistances[] = round(((float) ($leg['distance'] ?? 0)) / 1000, 1);
                        $legDurations[] = (int) max(1, round(((float) ($leg['duration'] ?? 0)) / 60));
                    }

                    // GeoJSON is [lon, lat]; Leaflet expects [lat, lon]
                    $geometry = [];
                    foreach ($route['geometry']['coordinates'] ?? [] as $point) {
                        if (is_array($point) && count($point) >= 2) {
                            $geometry[] = [round((float) $point[1], 5), round((float) $point[0], 5)];
                        }
                    }

                    return [
                        'total_distance_km' => round(((float) $route['distance']) / 1000, 1),
                        'total_duration_minutes' => (int) max(1, round(((float) $route['duration']) / 60)),
                        'leg_distances_km' => $legDistances,
                        'leg_durations_minutes' => $legDurations,
                        'geometry' => $geometry,
                        'source' => 'osrm',
                    ];
                }
            }
        } catch (\Throwable) {
            // Fallback below
        }

        return $this->buildHaversineFallback($cities);
    }

    /**
     * @param list<City> $cities
     *
     * @return array{
     *     total_distance_km: float,
     *     total_duration_minutes: int,
     *     leg_distances_km: list<float>,
     *     leg_durations_minutes: list<int>,
     *     geometry: list<array{0: float, 1: float}>,
     *     source: string
     * }
     */
    public function buildHaversineFallback(array $cities): array
    {
        $legDistances = [];
        $legDurations = [];
        $geometry = [];
        $totalDistance = 0.0;
        $totalDuration = 0;

        foreach ($cities as $idx => $city) {
            $geometry[] = [$city->getLatitude(), $city->getLongitude()];
            if ($idx === 0) {
                continue;
            }
            $prev = $cities[$idx - 1];
            $crowFlies = $this->haversineKm(
                $prev->getLatitude(),
                $prev->getLongitude(),
                $city->getLatitude(),
                $city->getLongitude()
            );
            $roadKm = round($crowFlies * 1.22, 1);
            $mins = (int) max(15, round(($roadKm / 78.0) * 60));

            $legDistances[] = $roadKm;
            $legDurations[] = $mins;
            $totalDistance += $roadKm;
            $totalDuration += $mins;
        }

        return [
            'total_distance_km' => round($totalDistance, 1),
            'total_duration_minutes' => $totalDuration,
            'leg_distances_km' => $legDistances,
            'leg_durations_minutes' => $legDurations,
            'geometry' => $geometry,
            'source' => 'haversine_fallback',
        ];
    }

    private function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLon / 2) ** 2);

        return 2 * $earthRadius * asin(min(1.0, sqrt($a)));
    }
}
