<?php

namespace App\Controller;

use App\Repository\CityRepository;
use App\Repository\ReservationRepository;
use App\Repository\TripRepository;
use App\Service\AnalyticsService;
use App\Service\MlPredictionClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/analytics')]
class AnalyticsController extends AbstractController
{
    #[Route('', name: 'app_analytics', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        AnalyticsService $analyticsService,
        MlPredictionClient $mlClient,
        CityRepository $cityRepository,
    ): Response {
        $metrics = $analyticsService->getDashboardMetrics();
        $modelInfo = $mlClient->getModelInfo();
        $cities = $cityRepository->findAllOrdered();

        $simulationResult = null;
        $simOriginId = $request->request->getInt('origin_id', 0);
        $simDestId = $request->request->getInt('dest_id', 0);
        $simDateStr = (string) $request->request->get('departure_date', (new \DateTimeImmutable('next friday 09:00'))->format('Y-m-d\TH:i'));

        if ($request->isMethod('POST') && $simOriginId > 0 && $simDestId > 0 && $simOriginId !== $simDestId) {
            $originCity = $cityRepository->find($simOriginId);
            $destCity = $cityRepository->find($simDestId);
            if ($originCity !== null && $destCity !== null) {
                try {
                    $dt = new \DateTimeImmutable($simDateStr);
                } catch (\Throwable) {
                    $dt = new \DateTimeImmutable('next friday 09:00');
                }
                // Distance approximative routière entre les deux villes
                $dLat = deg2rad($destCity->getLatitude() - $originCity->getLatitude());
                $dLon = deg2rad($destCity->getLongitude() - $originCity->getLongitude());
                $a = sin($dLat / 2) ** 2 + cos(deg2rad($originCity->getLatitude())) * cos(deg2rad($destCity->getLatitude())) * (sin($dLon / 2) ** 2);
                $distKm = round(2 * 6371.0 * asin(min(1.0, sqrt($a))) * 1.22, 1);

                $simulationResult = [
                    'origin' => $originCity->getName(),
                    'destination' => $destCity->getName(),
                    'distance_km' => $distKm,
                    'date' => $dt->format('d/m/Y H:i'),
                    'demand' => $mlClient->predictDemand($originCity->getName(), $destCity->getName(), $dt, $distKm),
                    'price' => $mlClient->suggestPrice($originCity->getName(), $destCity->getName(), $distKm, (int) round(($distKm / 78) * 60), 3, 'diesel', 'confort', $dt),
                ];
            }
        }

        return $this->render('analytics/index.html.twig', [
            'metrics' => $metrics,
            'modelInfo' => $modelInfo,
            'cities' => $cities,
            'simulationResult' => $simulationResult,
            'simOriginId' => $simOriginId,
            'simDestId' => $simDestId,
            'simDateStr' => $simDateStr,
        ]);
    }

    #[Route('/export/trips.csv', name: 'app_analytics_export_trips', methods: ['GET'])]
    public function exportTripsCsv(TripRepository $tripRepository): Response
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['trip_id', 'title', 'driver', 'departure_time', 'status', 'total_seats', 'distance_km', 'duration_min', 'suggested_price_mad'], ';', '"', '\\');

        foreach ($tripRepository->findAll() as $trip) {
            fputcsv($handle, [
                $trip->getId(),
                $trip->getTitle(),
                $trip->getDriver()?->getFullName(),
                $trip->getDepartureTime()->format('Y-m-d H:i:s'),
                $trip->getStatus(),
                $trip->getTotalSeats(),
                $trip->getTotalDistanceKm(),
                $trip->getEstimatedDurationMinutes(),
                $trip->getSuggestedPriceTotal(),
            ], ';', '"', '\\');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="safarshare_trips.csv"',
        ]);
    }

    #[Route('/export/reservations.csv', name: 'app_analytics_export_reservations', methods: ['GET'])]
    public function exportReservationsCsv(ReservationRepository $reservationRepository): Response
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['reservation_id', 'trip_id', 'passenger', 'origin_city', 'destination_city', 'segment_distance_km', 'seats_booked', 'unit_price_mad', 'total_price_mad', 'refund_amount_mad', 'status', 'payment_status', 'created_at'], ';', '"', '\\');

        foreach ($reservationRepository->findAll() as $res) {
            fputcsv($handle, [
                $res->getId(),
                $res->getTrip()?->getId(),
                $res->getPassenger()?->getFullName(),
                $res->getBoardingStop()?->getCity()?->getName(),
                $res->getAlightingStop()?->getCity()?->getName(),
                $res->getSegmentDistanceKm(),
                $res->getSeatsBooked(),
                $res->getUnitPrice(),
                $res->getTotalPrice(),
                $res->getRefundAmount(),
                $res->getStatus(),
                $res->getPaymentStatus(),
                $res->getCreatedAt()->format('Y-m-d H:i:s'),
            ], ';', '"', '\\');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="safarshare_reservations.csv"',
        ]);
    }
}
