<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class MlPredictionClient
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(default::ML_SERVICE_URL)%')]
        private readonly ?string $mlServiceUrl = null,
    ) {
    }

    /**
     * Appelle le microservice Python FastAPI pour prédire la demande d'un corridor.
     *
     * @return array{predicted_bookings: float, demand_level: string, confidence_note: string, source: string}
     */
    public function predictDemand(
        string $originCity,
        string $destinationCity,
        \DateTimeImmutable $departureAt,
        float $distanceKm,
    ): array {
        $baseUrl = rtrim($this->mlServiceUrl ?? '', '/');
        if ($baseUrl !== '') {
            try {
                $response = $this->httpClient->request('POST', $baseUrl . '/api/ml/predict-demand', [
                    'json' => [
                        'origin_city' => $originCity,
                        'destination_city' => $destinationCity,
                        'day_of_week' => (int) $departureAt->format('N'), // 1=Mon..7=Sun
                        'hour_of_day' => (int) $departureAt->format('G'),
                        'month' => (int) $departureAt->format('n'),
                        'distance_km' => $distanceKm,
                    ],
                    'timeout' => 2.5,
                ]);

                if ($response->getStatusCode() === 200) {
                    $data = $response->toArray(false);
                    if (isset($data['predicted_bookings'])) {
                        $data['source'] = 'ml_service';

                        return $data;
                    }
                }
            } catch (\Throwable) {
                // Fallback below
            }
        }

        // Heuristique de repli si le microservice Python n'est pas démarré
        $day = (int) $departureAt->format('N');
        $isWeekend = in_array($day, [5, 6, 7], true);
        $score = $isWeekend ? 3.4 : 2.1;
        if ($distanceKm >= 150 && $distanceKm <= 350) {
            $score += 0.6;
        }
        $level = $score >= 3.5 ? 'Forte' : ($score >= 2.5 ? 'Modérée' : 'Calme');

        return [
            'predicted_bookings' => round($score, 1),
            'demand_level' => $level,
            'confidence_note' => 'Estimation locale (microservice ML hors ligne)',
            'source' => 'fallback',
        ];
    }

    /**
     * Appelle le microservice Python FastAPI pour obtenir un prix conseillé dynamique.
     *
     * @return array{suggested_price_mad: float, price_per_km: float, range_min: float, range_max: float, factors: list<string>, source: string}
     */
    public function suggestPrice(
        string $originCity,
        string $destinationCity,
        float $distanceKm,
        int $durationMinutes,
        int $seatsOffered,
        string $fuelType,
        string $comfortLevel,
        \DateTimeImmutable $departureAt,
    ): array {
        $baseUrl = rtrim($this->mlServiceUrl ?? '', '/');
        if ($baseUrl !== '') {
            try {
                $response = $this->httpClient->request('POST', $baseUrl . '/api/ml/suggest-price', [
                    'json' => [
                        'origin_city' => $originCity,
                        'destination_city' => $destinationCity,
                        'distance_km' => $distanceKm,
                        'duration_minutes' => $durationMinutes,
                        'seats_offered' => $seatsOffered,
                        'fuel_type' => $fuelType,
                        'comfort_level' => $comfortLevel,
                        'day_of_week' => (int) $departureAt->format('N'),
                        'hour_of_day' => (int) $departureAt->format('G'),
                    ],
                    'timeout' => 2.5,
                ]);

                if ($response->getStatusCode() === 200) {
                    $data = $response->toArray(false);
                    if (isset($data['suggested_price_mad'])) {
                        $data['source'] = 'ml_service';

                        return $data;
                    }
                }
            } catch (\Throwable) {
                // Fallback below
            }
        }

        $multiplier = match ($comfortLevel) {
            'premium' => 1.15,
            'confort' => 1.05,
            default => 1.0,
        };
        $price = max(15.0, round(($distanceKm * 0.42 * $multiplier) / 5) * 5);

        return [
            'suggested_price_mad' => (float) $price,
            'price_per_km' => $distanceKm > 0 ? round($price / $distanceKm, 2) : 0.42,
            'range_min' => (float) max(10.0, round(($price * 0.85) / 5) * 5),
            'range_max' => (float) round(($price * 1.2) / 5) * 5,
            'factors' => ['Distance routière', 'Confort véhicule (' . $comfortLevel . ')'],
            'source' => 'fallback',
        ];
    }

    /**
     * Score et classe les trajets candidats pour un passager.
     *
     * @param list<array{
     *     trip: \App\Entity\Trip,
     *     boardingStop: \App\Entity\TripStop,
     *     alightingStop: \App\Entity\TripStop,
     *     availableSeats: int,
     *     segmentPrice: float
     * }> $candidates
     *
     * @return list<array{
     *     trip: \App\Entity\Trip,
     *     boardingStop: \App\Entity\TripStop,
     *     alightingStop: \App\Entity\TripStop,
     *     availableSeats: int,
     *     segmentPrice: float,
     *     recommendationScore: float,
     *     recommendationReasons: list<string>,
     *     mlSource: string
     * }>
     */
    public function rankRecommendations(array $candidates, int $seatsNeeded = 1): array
    {
        if ($candidates === []) {
            return [];
        }

        $payload = [];
        foreach ($candidates as $idx => $item) {
            $trip = $item['trip'];
            $boarding = $item['boardingStop'];
            $alighting = $item['alightingStop'];
            $dist = max(1.0, $alighting->getDistanceFromStartKm() - $boarding->getDistanceFromStartKm());
            $driver = $trip->getDriver();
            $isExactDirect = $boarding->getStopOrder() === 0 && $alighting->getStopOrder() === ($trip->getDestinationStop()?->getStopOrder() ?? 0);

            $payload[] = [
                'index' => $idx,
                'trip_id' => $trip->getId(),
                'segment_price' => $item['segmentPrice'],
                'distance_km' => $dist,
                'price_per_km' => round($item['segmentPrice'] / $dist, 3),
                'available_seats' => $item['availableSeats'],
                'seats_needed' => $seatsNeeded,
                'driver_rating' => $driver?->getAverageRating() ?? 4.0,
                'driver_reviews_count' => $driver?->getReviewsCount() ?? 0,
                'driver_verified' => $driver?->isDriverVerified() ?? false,
                'comfort_level' => $trip->getVehicle()?->getComfortLevel() ?? 'standard',
                'is_direct' => $isExactDirect,
                'intermediate_stops_count' => max(0, $alighting->getStopOrder() - $boarding->getStopOrder() - 1),
            ];
        }

        $scoresByIndex = [];
        $source = 'fallback';
        $baseUrl = rtrim($this->mlServiceUrl ?? '', '/');

        if ($baseUrl !== '') {
            try {
                $response = $this->httpClient->request('POST', $baseUrl . '/api/ml/recommend-trips', [
                    'json' => ['candidates' => $payload],
                    'timeout' => 2.5,
                ]);
                if ($response->getStatusCode() === 200) {
                    $data = $response->toArray(false);
                    foreach ($data['ranked'] ?? [] as $row) {
                        $scoresByIndex[(int) $row['index']] = [
                            'score' => (float) $row['score'],
                            'reasons' => (array) ($row['reasons'] ?? []),
                        ];
                    }
                    if ($scoresByIndex !== []) {
                        $source = 'ml_service';
                    }
                }
            } catch (\Throwable) {
                // Fallback below
            }
        }

        $ranked = [];
        foreach ($candidates as $idx => $item) {
            if (isset($scoresByIndex[$idx])) {
                $score = $scoresByIndex[$idx]['score'];
                $reasons = $scoresByIndex[$idx]['reasons'];
            } else {
                $p = $payload[$idx];
                $score = 60.0
                    + min(15.0, ($p['driver_rating'] / 5.0) * 15.0)
                    + ($p['is_direct'] ? 8.0 : 2.0)
                    + ($p['driver_verified'] ? 7.0 : 0.0)
                    + ($p['price_per_km'] <= 0.45 ? 10.0 : 4.0);
                $reasons = [];
                if ($p['driver_rating'] >= 4.5) {
                    $reasons[] = 'Conducteur très bien noté';
                }
                if ($p['price_per_km'] <= 0.45) {
                    $reasons[] = 'Tarif compétitif';
                }
                if ($p['is_direct']) {
                    $reasons[] = 'Trajet direct';
                }
            }

            $item['recommendationScore'] = round(min(99.5, max(10.0, $score)), 1);
            $item['recommendationReasons'] = $reasons;
            $item['mlSource'] = $source;
            $ranked[] = $item;
        }

        usort($ranked, static fn (array $a, array $b): int => $b['recommendationScore'] <=> $a['recommendationScore']);

        return $ranked;
    }

    /**
     * Récupère les métriques d'entraînement des modèles ML pour affichage dans l'interface Analytics.
     *
     * @return array<string, mixed>|null
     */
    public function getModelInfo(): ?array
    {
        $baseUrl = rtrim($this->mlServiceUrl ?? '', '/');
        if ($baseUrl === '') {
            return null;
        }

        try {
            $response = $this->httpClient->request('GET', $baseUrl . '/api/ml/model-info', [
                'timeout' => 2.0,
            ]);
            if ($response->getStatusCode() === 200) {
                return $response->toArray(false);
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }
}
