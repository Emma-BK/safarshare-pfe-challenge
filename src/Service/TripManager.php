<?php

namespace App\Service;

use App\Entity\Trip;
use App\Exception\TripModificationNotAllowedException;

class TripManager
{
    public const BASE_RATE_MAD_PER_KM = 0.42;

    /**
     * Empêche la modification des horaires ou la suppression d'étapes dès qu'il existe
     * au moins une réservation active sur le trajet.
     */
    public function assertCanModifyRouteOrSchedule(Trip $trip): void
    {
        if ($trip->hasActiveReservations()) {
            throw new TripModificationNotAllowedException(
                'Ce trajet possède déjà des réservations confirmées : les horaires et étapes ne peuvent plus être modifiés. Vous pouvez uniquement annuler le trajet (remboursement 100%) ou modifier les notes.'
            );
        }
    }

    /**
     * Calcule un tarif conseillé par défaut selon la distance routière (OSRM/Haversine)
     * et le croise avec la prédiction ML si disponible.
     *
     * @return array{suggested_total: float, min_total: float, max_total: float, per_km: float}
     */
    public function computeSuggestedPrice(float $distanceKm, int $seats = 3, ?float $mlSuggestedTotal = null): array
    {
        $baseline = round(max(15.0, ($distanceKm * self::BASE_RATE_MAD_PER_KM)) / 5) * 5;
        if ($mlSuggestedTotal !== null && $mlSuggestedTotal > 0) {
            $suggested = round((0.4 * $baseline + 0.6 * $mlSuggestedTotal) / 5) * 5;
        } else {
            $suggested = $baseline;
        }

        return [
            'suggested_total' => (float) $suggested,
            'min_total' => (float) max(10.0, round(($suggested * 0.8) / 5) * 5),
            'max_total' => (float) round(($suggested * 1.25) / 5) * 5,
            'per_km' => $distanceKm > 0 ? round($suggested / $distanceKm, 2) : self::BASE_RATE_MAD_PER_KM,
        ];
    }
}
