<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\Trip;
use App\Repository\ReservationRepository;
use App\Repository\ReviewRepository;
use App\Repository\TripRepository;
use App\Repository\UserRepository;

class AnalyticsService
{
    public function __construct(
        private readonly TripRepository $tripRepository,
        private readonly ReservationRepository $reservationRepository,
        private readonly ReviewRepository $reviewRepository,
        private readonly UserRepository $userRepository,
    ) {
    }

    /**
     * Calcule l'ensemble des KPI et séries temporelles pour le tableau de bord analytique.
     *
     * @return array<string, mixed>
     */
    public function getDashboardMetrics(): array
    {
        $trips = $this->tripRepository->findAll();
        $reservations = $this->reservationRepository->findAll();

        $totalTrips = count($trips);
        $publishedTrips = 0;
        $completedTrips = 0;
        $cancelledTrips = 0;

        $fillRates = [];
        $cityDemand = [];
        $corridorDemand = [];

        foreach ($trips as $trip) {
            match ($trip->getStatus()) {
                Trip::STATUS_PUBLISHED => ++$publishedTrips,
                Trip::STATUS_COMPLETED => ++$completedTrips,
                Trip::STATUS_CANCELLED => ++$cancelledTrips,
                default => null,
            };

            if ($trip->getStatus() !== Trip::STATUS_CANCELLED && $trip->getTotalSeats() > 0) {
                $occupiedPerSeg = $trip->getOccupiedSeatsPerSegment();
                if ($occupiedPerSeg !== []) {
                    $avgOccupied = array_sum($occupiedPerSeg) / count($occupiedPerSeg);
                    $fillRates[] = min(100.0, ($avgOccupied / $trip->getTotalSeats()) * 100.0);
                }
            }
        }

        $totalReservations = count($reservations);
        $activeOrCompletedReservations = 0;
        $cancelledReservations = 0;
        $grossRevenue = 0.0;
        $refundedTotal = 0.0;
        $pricePerKmSamples = [];
        $seatsBookedTotal = 0;
        $revenueByDay = [];

        foreach ($reservations as $reservation) {
            $boardingCity = $reservation->getBoardingStop()?->getCity()?->getName() ?? 'Inconnue';
            $alightingCity = $reservation->getAlightingStop()?->getCity()?->getName() ?? 'Inconnue';

            $cityDemand[$boardingCity] = ($cityDemand[$boardingCity] ?? 0) + $reservation->getSeatsBooked();
            $cityDemand[$alightingCity] = ($cityDemand[$alightingCity] ?? 0) + $reservation->getSeatsBooked();

            $corridor = $boardingCity . ' → ' . $alightingCity;
            if (!isset($corridorDemand[$corridor])) {
                $corridorDemand[$corridor] = ['corridor' => $corridor, 'bookings' => 0, 'seats' => 0, 'revenue' => 0.0];
            }
            ++$corridorDemand[$corridor]['bookings'];
            $corridorDemand[$corridor]['seats'] += $reservation->getSeatsBooked();

            if ($reservation->isOccupyingSeats()) {
                ++$activeOrCompletedReservations;
                $seatsBookedTotal += $reservation->getSeatsBooked();
                $grossRevenue += $reservation->getTotalPrice();
                $corridorDemand[$corridor]['revenue'] += $reservation->getTotalPrice();

                $dist = $reservation->getSegmentDistanceKm();
                if ($dist > 0 && $reservation->getUnitPrice() > 0) {
                    $pricePerKmSamples[] = $reservation->getUnitPrice() / $dist;
                }

                $dayKey = $reservation->getCreatedAt()->format('Y-m-d');
                $revenueByDay[$dayKey] = ($revenueByDay[$dayKey] ?? 0.0) + $reservation->getTotalPrice();
            } else {
                ++$cancelledReservations;
                $grossRevenue += $reservation->getTotalPrice();
                $refundedTotal += $reservation->getRefundAmount();
            }
        }

        arsort($cityDemand);
        uasort($corridorDemand, static fn (array $a, array $b): int => $b['seats'] <=> $a['seats']);
        ksort($revenueByDay);

        $avgFillRate = $fillRates !== [] ? round(array_sum($fillRates) / count($fillRates), 1) : 0.0;
        $avgPricePerKm = $pricePerKmSamples !== [] ? round(array_sum($pricePerKmSamples) / count($pricePerKmSamples), 2) : 0.42;
        $cancellationRate = $totalReservations > 0 ? round(($cancelledReservations / $totalReservations) * 100.0, 1) : 0.0;
        $netRevenue = round(max(0.0, $grossRevenue - $refundedTotal), 2);

        return [
            'kpis' => [
                'total_trips' => $totalTrips,
                'published_trips' => $publishedTrips,
                'completed_trips' => $completedTrips,
                'cancelled_trips' => $cancelledTrips,
                'total_reservations' => $totalReservations,
                'active_reservations' => $activeOrCompletedReservations,
                'cancelled_reservations' => $cancelledReservations,
                'seats_booked_total' => $seatsBookedTotal,
                'avg_fill_rate' => $avgFillRate,
                'gross_revenue' => round($grossRevenue, 2),
                'net_revenue' => $netRevenue,
                'refunded_total' => round($refundedTotal, 2),
                'avg_price_per_km' => $avgPricePerKm,
                'cancellation_rate' => $cancellationRate,
                'total_users' => $this->userRepository->count([]),
                'total_reviews' => $this->reviewRepository->count([]),
            ],
            'top_cities' => array_slice($cityDemand, 0, 8, true),
            'top_corridors' => array_values(array_slice($corridorDemand, 0, 6)),
            'revenue_by_day' => $revenueByDay,
            'trip_status_breakdown' => [
                'Publiés' => $publishedTrips,
                'Terminés' => $completedTrips,
                'Annulés' => $cancelledTrips,
            ],
        ];
    }
}
