<?php

namespace App\Controller;

use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Exception\BusinessRuleException;
use App\Repository\CityRepository;
use App\Repository\TripRepository;
use App\Repository\TripStopRepository;
use App\Repository\VehicleRepository;
use App\Service\MlPredictionClient;
use App\Service\OsrmService;
use App\Service\ReservationManager;
use App\Service\TripManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/trips')]
class TripController extends AbstractController
{
    #[Route('/publish', name: 'app_trip_publish', methods: ['GET', 'POST'])]
    public function publish(
        Request $request,
        CityRepository $cityRepository,
        VehicleRepository $vehicleRepository,
        OsrmService $osrmService,
        TripManager $tripManager,
        MlPredictionClient $mlClient,
        EntityManagerInterface $entityManager,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $vehicles = $vehicleRepository->findBy(['owner' => $user], ['id' => 'DESC']);
        $cities = $cityRepository->findAllOrdered();
        $errors = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('publish_trip', (string) $request->request->get('_csrf_token'))) {
                $errors[] = 'Jeton CSRF invalide.';
            } else {
                $vehicleId = $request->request->getInt('vehicle_id', 0);
                $vehicle = $vehicleRepository->findOneBy(['id' => $vehicleId, 'owner' => $user]);
                $totalSeats = $request->request->getInt('total_seats', 3);
                $departureStr = (string) $request->request->get('departure_time', '');
                $notes = trim((string) $request->request->get('notes', ''));
                $luggageAllowed = $request->request->getBoolean('luggage_allowed', true);
                $smokingAllowed = $request->request->getBoolean('smoking_allowed', false);

                /** @var list<int> $stopCityIds */
                $stopCityIds = array_values(array_filter(array_map('intval', $request->request->all('stop_cities'))));
                /** @var list<float> $stopPrices */
                $stopPrices = array_map('floatval', $request->request->all('stop_prices'));

                if ($vehicle === null) {
                    $errors[] = 'Veuillez sélectionner un de vos véhicules.';
                } elseif ($totalSeats < 1 || $totalSeats > $vehicle->getSeatsCapacity()) {
                    $errors[] = sprintf('Le nombre de places doit être compris entre 1 et %d (capacité du véhicule).', $vehicle->getSeatsCapacity());
                }

                try {
                    $departureAt = new \DateTimeImmutable($departureStr);
                    if ($departureAt <= new \DateTimeImmutable('-10 minutes')) {
                        $errors[] = 'La date de départ doit être dans le futur.';
                    }
                } catch (\Throwable) {
                    $errors[] = 'Date et heure de départ invalides.';
                    $departureAt = new \DateTimeImmutable('+1 day 08:00');
                }

                $orderedCities = [];
                foreach ($stopCityIds as $cid) {
                    $c = $cityRepository->find($cid);
                    if ($c !== null) {
                        $orderedCities[] = $c;
                    }
                }

                if (count($orderedCities) < 2) {
                    $errors[] = 'Un trajet doit comporter au moins 2 villes (départ et arrivée).';
                } elseif (count(array_unique(array_map(static fn ($c) => $c->getId(), $orderedCities))) !== count($orderedCities)) {
                    $errors[] = 'Chaque étape du trajet doit être une ville distincte.';
                }

                if ($errors === [] && $vehicle !== null) {
                    $route = $osrmService->calculateRoute($orderedCities);
                    $origin = $orderedCities[0];
                    $dest = $orderedCities[array_key_last($orderedCities)];

                    $mlPrice = $mlClient->suggestPrice(
                        $origin->getName(),
                        $dest->getName(),
                        $route['total_distance_km'],
                        $route['total_duration_minutes'],
                        $totalSeats,
                        $vehicle->getFuelType(),
                        $vehicle->getComfortLevel(),
                        $departureAt
                    );
                    $pricing = $tripManager->computeSuggestedPrice(
                        $route['total_distance_km'],
                        $totalSeats,
                        $mlPrice['suggested_price_mad'] ?? null
                    );

                    $trip = (new Trip())
                        ->setDriver($user)
                        ->setVehicle($vehicle)
                        ->setTitle(implode(' → ', array_map(static fn ($c) => $c->getName(), $orderedCities)))
                        ->setDepartureTime($departureAt)
                        ->setTotalSeats($totalSeats)
                        ->setTotalDistanceKm($route['total_distance_km'])
                        ->setEstimatedDurationMinutes($route['total_duration_minutes'])
                        ->setSuggestedPriceTotal($pricing['suggested_total'])
                        ->setRouteGeometryJson(json_encode($route['geometry'], JSON_THROW_ON_ERROR))
                        ->setNotes($notes !== '' ? $notes : null)
                        ->setLuggageAllowed($luggageAllowed)
                        ->setSmokingAllowed($smokingAllowed)
                        ->setStatus(Trip::STATUS_PUBLISHED);

                    $cumDist = 0.0;
                    $cumMins = 0;
                    $prevPrice = 0.0;
                    $totalDist = max(1.0, $route['total_distance_km']);

                    foreach ($orderedCities as $idx => $city) {
                        if ($idx > 0) {
                            $cumDist += $route['leg_distances_km'][$idx - 1] ?? 0.0;
                            $cumMins += $route['leg_durations_minutes'][$idx - 1] ?? 0;
                        }
                        $manualPrice = $stopPrices[$idx] ?? 0.0;
                        if ($idx === 0) {
                            $priceFromStart = 0.0;
                        } else {
                            $defaultCumPrice = round(($cumDist / $totalDist) * $pricing['suggested_total'] / 5) * 5;
                            $priceFromStart = $manualPrice > $prevPrice ? $manualPrice : max($prevPrice + 15.0, $defaultCumPrice);
                        }
                        $prevPrice = $priceFromStart;

                        $stop = (new TripStop())
                            ->setCity($city)
                            ->setStopOrder($idx)
                            ->setDepartureAt($departureAt->modify(sprintf('+%d minutes', $cumMins)))
                            ->setDistanceFromStartKm($cumDist)
                            ->setPriceFromStart($priceFromStart);
                        $trip->addStop($stop);
                    }

                    $entityManager->persist($trip);
                    $entityManager->flush();

                    $this->addFlash('success', sprintf('Trajet "%s" publié avec succès (%s km).', $trip->getTitle(), $trip->getTotalDistanceKm()));

                    return $this->redirectToRoute('app_trip_show', ['id' => $trip->getId()]);
                }
            }
        }

        return $this->render('trip/publish.html.twig', [
            'vehicles' => $vehicles,
            'cities' => $cities,
            'errors' => $errors,
        ]);
    }

    #[Route('/{id<\d+>}', name: 'app_trip_show', methods: ['GET'])]
    public function show(
        Trip $trip,
        TripRepository $tripRepository,
        MlPredictionClient $mlClient,
    ): Response {
        $stops = $trip->getOrderedStops();
        $occupiedPerSegment = $trip->getOccupiedSeatsPerSegment();

        $segmentsInfo = [];
        for ($i = 0; $i < count($stops) - 1; ++$i) {
            $occupied = $occupiedPerSegment[$i] ?? 0;
            $segmentsInfo[] = [
                'from' => $stops[$i],
                'to' => $stops[$i + 1],
                'occupied' => $occupied,
                'available' => max(0, $trip->getTotalSeats() - $occupied),
                'price' => round($stops[$i + 1]->getPriceFromStart() - $stops[$i]->getPriceFromStart(), 2),
            ];
        }

        // Prédiction de demande IA sur l'axe principal
        $origin = $trip->getOriginStop()?->getCity()?->getName() ?? '';
        $dest = $trip->getDestinationStop()?->getCity()?->getName() ?? '';
        $demandForecast = ($origin !== '' && $dest !== '')
            ? $mlClient->predictDemand($origin, $dest, $trip->getDepartureTime(), $trip->getTotalDistanceKm())
            : null;

        return $this->render('trip/show.html.twig', [
            'trip' => $trip,
            'stops' => $stops,
            'segmentsInfo' => $segmentsInfo,
            'demandForecast' => $demandForecast,
        ]);
    }

    #[Route('/{id<\d+>}/book', name: 'app_trip_book', methods: ['POST'])]
    public function book(
        Trip $trip,
        Request $request,
        TripStopRepository $tripStopRepository,
        ReservationManager $reservationManager,
    ): Response {
        if (!$this->isCsrfTokenValid('book_trip_' . $trip->getId(), (string) $request->request->get('_csrf_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_trip_show', ['id' => $trip->getId()]);
        }

        /** @var User $passenger */
        $passenger = $this->getUser();
        $boardingId = $request->request->getInt('boarding_stop_id', 0);
        $alightingId = $request->request->getInt('alighting_stop_id', 0);
        $seats = $request->request->getInt('seats_booked', 1);

        $boardingStop = $tripStopRepository->find($boardingId);
        $alightingStop = $tripStopRepository->find($alightingId);

        if ($boardingStop === null || $alightingStop === null) {
            $this->addFlash('error', 'Veuillez sélectionner une étape de montée et de descente valides.');

            return $this->redirectToRoute('app_trip_show', ['id' => $trip->getId()]);
        }

        try {
            $reservation = $reservationManager->createReservation($trip, $passenger, $boardingStop, $alightingStop, $seats);
            $this->addFlash('success', sprintf(
                'Réservation confirmée (%d place(s), %s → %s) ! Paiement simulé validé (%s MAD — Réf. %s).',
                $reservation->getSeatsBooked(),
                $boardingStop->getCity()?->getName(),
                $alightingStop->getCity()?->getName(),
                number_format($reservation->getTotalPrice(), 2),
                $reservation->getPaymentReference()
            ));

            return $this->redirectToRoute('app_reservations_my');
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_trip_show', ['id' => $trip->getId()]);
        }
    }

    #[Route('/{id<\d+>}/complete', name: 'app_trip_complete', methods: ['POST'])]
    public function complete(
        Trip $trip,
        Request $request,
        ReservationManager $reservationManager,
    ): Response {
        if (!$this->isCsrfTokenValid('complete_trip_' . $trip->getId(), (string) $request->request->get('_csrf_token'))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_trip_show', ['id' => $trip->getId()]);
        }

        /** @var User $user */
        $user = $this->getUser();
        try {
            $reservationManager->completeTrip($trip, $user);
            $this->addFlash('success', 'Trajet marqué comme effectué ! Les passagers et le conducteur peuvent maintenant déposer leurs avis.');
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_trip_show', ['id' => $trip->getId()]);
    }

    #[Route('/{id<\d+>}/cancel', name: 'app_trip_cancel', methods: ['POST'])]
    public function cancel(
        Trip $trip,
        Request $request,
        ReservationManager $reservationManager,
    ): Response {
        if (!$this->isCsrfTokenValid('cancel_trip_' . $trip->getId(), (string) $request->request->get('_csrf_token'))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_trip_show', ['id' => $trip->getId()]);
        }

        /** @var User $user */
        $user = $this->getUser();
        $reason = trim((string) $request->request->get('reason', ''));

        try {
            $reservationManager->cancelTripByDriver($trip, $user, $reason !== '' ? $reason : null);
            $this->addFlash('info', 'Trajet annulé par le conducteur. Tous les passagers confirmés ont été remboursés à 100% (simulé).');
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_driver_dashboard');
    }
}
