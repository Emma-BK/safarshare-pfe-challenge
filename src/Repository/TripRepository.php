<?php

namespace App\Repository;

use App\Entity\City;
use App\Entity\Trip;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Trip>
 */
class TripRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Trip::class);
    }

    /**
     * Recherche les trajets publiés contenant une étape départ avant une étape arrivée.
     *
     * @return list<array{trip: Trip, boardingStop: \App\Entity\TripStop, alightingStop: \App\Entity\TripStop, availableSeats: int, segmentPrice: float}>
     */
    public function searchMatchingSegments(
        ?City $originCity,
        ?City $destinationCity,
        ?\DateTimeImmutable $date = null,
        int $minSeats = 1,
    ): array {
        $qb = $this->createQueryBuilder('t')
            ->innerJoin('t.stops', 'bs')
            ->innerJoin('t.stops', 'asStop')
            ->addSelect('bs', 'asStop', 'd', 'v')
            ->innerJoin('t.driver', 'd')
            ->innerJoin('t.vehicle', 'v')
            ->where('t.status = :status')
            ->andWhere('bs.stopOrder < asStop.stopOrder')
            ->setParameter('status', Trip::STATUS_PUBLISHED)
            ->orderBy('bs.departureAt', 'ASC');

        if ($originCity !== null) {
            $qb->andWhere('bs.city = :origin')->setParameter('origin', $originCity);
        } else {
            $qb->andWhere('bs.stopOrder = 0');
        }

        if ($destinationCity !== null) {
            $qb->andWhere('asStop.city = :dest')->setParameter('dest', $destinationCity);
        }

        if ($date !== null) {
            $startOfDay = $date->setTime(0, 0, 0);
            $endOfDay = $date->setTime(23, 59, 59);
            $qb->andWhere('bs.departureAt BETWEEN :start AND :end')
                ->setParameter('start', $startOfDay)
                ->setParameter('end', $endOfDay);
        } else {
            $qb->andWhere('bs.departureAt >= :now')
                ->setParameter('now', new \DateTimeImmutable('-2 hours'));
        }

        $trips = $qb->getQuery()->getResult();
        $results = [];

        foreach ($trips as $trip) {
            if (!$trip instanceof Trip) {
                continue;
            }
            $stops = $trip->getOrderedStops();
            $boarding = null;
            $alighting = null;

            foreach ($stops as $stop) {
                if ($originCity !== null && $stop->getCity()?->getId() === $originCity->getId() && $boarding === null) {
                    $boarding = $stop;
                }
                if ($destinationCity !== null && $stop->getCity()?->getId() === $destinationCity->getId()) {
                    if ($boarding === null || $stop->getStopOrder() > $boarding->getStopOrder()) {
                        $alighting = $stop;
                    }
                }
            }

            if ($originCity === null) {
                $boarding = $trip->getOriginStop();
            }
            if ($destinationCity === null) {
                $alighting = $trip->getDestinationStop();
            }

            if ($boarding === null || $alighting === null || $boarding->getStopOrder() >= $alighting->getStopOrder()) {
                continue;
            }

            $available = $trip->getAvailableSeatsBetween($boarding, $alighting);
            if ($available < $minSeats) {
                continue;
            }

            $segmentPrice = max(0.0, round($alighting->getPriceFromStart() - $boarding->getPriceFromStart(), 2));
            $results[] = [
                'trip' => $trip,
                'boardingStop' => $boarding,
                'alightingStop' => $alighting,
                'availableSeats' => $available,
                'segmentPrice' => $segmentPrice,
            ];
        }

        return $results;
    }

    /** @return list<Trip> */
    public function findUpcomingPublished(int $limit = 6): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.status = :status')
            ->andWhere('t.departureTime >= :now')
            ->setParameter('status', Trip::STATUS_PUBLISHED)
            ->setParameter('now', new \DateTimeImmutable('-2 hours'))
            ->orderBy('t.departureTime', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
