<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Exception\BusinessRuleException;
use App\Exception\CancellationNotAllowedException;
use App\Exception\InsufficientSeatsException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

class ReservationManager
{
    public const PASSENGER_FREE_CANCEL_HOURS = 24;
    public const PASSENGER_MIN_CANCEL_HOURS = 2;
    public const PASSENGER_LATE_REFUND_RATE = 0.70;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Crée une réservation de façon atomique avec verrouillage pessimiste sur le trajet
     * afin d'empêcher toute surréservation en cas de requêtes concurrentes.
     */
    public function createReservation(
        Trip $trip,
        User $passenger,
        TripStop $boardingStop,
        TripStop $alightingStop,
        int $seatsBooked,
        ?\DateTimeImmutable $now = null,
    ): Reservation {
        $now ??= new \DateTimeImmutable();

        if ($seatsBooked < 1) {
            throw new BusinessRuleException('Vous devez réserver au moins 1 place.');
        }

        if ($trip->getId() === null || $boardingStop->getId() === null || $alightingStop->getId() === null) {
            throw new BusinessRuleException('Le trajet et ses étapes doivent être enregistrés.');
        }

        if ($boardingStop->getTrip()?->getId() !== $trip->getId() || $alightingStop->getTrip()?->getId() !== $trip->getId()) {
            throw new BusinessRuleException('Les étapes sélectionnées n’appartiennent pas à ce trajet.');
        }

        if ($boardingStop->getStopOrder() >= $alightingStop->getStopOrder()) {
            throw new BusinessRuleException('L’étape de montée doit précéder l’étape de descente.');
        }

        if ($trip->getDriver()?->getId() === $passenger->getId()) {
            throw new BusinessRuleException('Un conducteur ne peut pas réserver sur son propre trajet.');
        }

        if ($boardingStop->getDepartureAt() <= $now) {
            throw new BusinessRuleException('Impossible de réserver une étape dont le départ est déjà passé.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($trip, $passenger, $boardingStop, $alightingStop, $seatsBooked): Reservation {
            /** @var Trip|null $lockedTrip */
            $lockedTrip = $this->entityManager->find(Trip::class, $trip->getId(), LockMode::PESSIMISTIC_WRITE);
            if ($lockedTrip === null) {
                throw new BusinessRuleException('Trajet introuvable.');
            }

            if ($lockedTrip->getStatus() !== Trip::STATUS_PUBLISHED) {
                throw new BusinessRuleException('Ce trajet n’est plus ouvert aux réservations.');
            }

            $availableSeats = $this->computeAvailableSeatsLocked(
                $lockedTrip,
                $boardingStop->getStopOrder(),
                $alightingStop->getStopOrder()
            );

            if ($seatsBooked > $availableSeats) {
                throw new InsufficientSeatsException(sprintf(
                    'Places insuffisantes sur cette portion : %d demandée(s), %d disponible(s).',
                    $seatsBooked,
                    $availableSeats
                ));
            }

            $unitPrice = max(0.0, round($alightingStop->getPriceFromStart() - $boardingStop->getPriceFromStart(), 2));
            $totalPrice = round($unitPrice * $seatsBooked, 2);

            $reservation = (new Reservation())
                ->setTrip($lockedTrip)
                ->setPassenger($passenger)
                ->setBoardingStop($boardingStop)
                ->setAlightingStop($alightingStop)
                ->setSeatsBooked($seatsBooked)
                ->setUnitPrice($unitPrice)
                ->setTotalPrice($totalPrice)
                ->setStatus(Reservation::STATUS_CONFIRMED)
                ->setPaymentStatus(Reservation::PAYMENT_SIMULATED_PAID);

            $lockedTrip->getReservations()->add($reservation);
            $this->entityManager->persist($reservation);
            $this->entityManager->flush();

            return $reservation;
        });
    }

    /**
     * Calcule directement en base (sous verrou) les places restantes entre deux ordres d'étapes.
     */
    public function computeAvailableSeatsLocked(Trip $trip, int $boardingOrder, int $alightingOrder): int
    {
        if ($boardingOrder >= $alightingOrder) {
            return 0;
        }

        /** @var list<Reservation> $activeReservations */
        $activeReservations = $this->entityManager->createQueryBuilder()
            ->select('r', 'bs', 'asStop')
            ->from(Reservation::class, 'r')
            ->innerJoin('r.boardingStop', 'bs')
            ->innerJoin('r.alightingStop', 'asStop')
            ->where('r.trip = :trip')
            ->andWhere('r.status IN (:activeStatuses)')
            ->setParameter('trip', $trip)
            ->setParameter('activeStatuses', [Reservation::STATUS_CONFIRMED, Reservation::STATUS_COMPLETED])
            ->getQuery()
            ->getResult();

        $maxOccupied = 0;
        for ($seg = $boardingOrder; $seg < $alightingOrder; ++$seg) {
            $occupiedOnSegment = 0;
            foreach ($activeReservations as $res) {
                $rStart = $res->getBoardingStop()?->getStopOrder() ?? 0;
                $rEnd = $res->getAlightingStop()?->getStopOrder() ?? 0;
                if ($rStart <= $seg && $seg < $rEnd) {
                    $occupiedOnSegment += $res->getSeatsBooked();
                }
            }
            if ($occupiedOnSegment > $maxOccupied) {
                $maxOccupied = $occupiedOnSegment;
            }
        }

        return max(0, $trip->getTotalSeats() - $maxOccupied);
    }

    /**
     * Règle d'annulation passager :
     * - >= 24h avant le départ de son étape : remboursement 100%
     * - entre 2h et 24h avant le départ : remboursement 70% (pénalité 30%)
     * - < 2h avant le départ : annulation refusée
     */
    public function cancelByPassenger(
        Reservation $reservation,
        User $actor,
        ?string $reason = null,
        ?\DateTimeImmutable $now = null,
    ): Reservation {
        $now ??= new \DateTimeImmutable();

        $isAdmin = in_array('ROLE_ADMIN', $actor->getRoles(), true);
        if (!$isAdmin && $reservation->getPassenger()?->getId() !== $actor->getId()) {
            throw new CancellationNotAllowedException('Vous ne pouvez annuler que vos propres réservations.');
        }

        if ($reservation->getStatus() !== Reservation::STATUS_CONFIRMED) {
            throw new CancellationNotAllowedException('Seule une réservation confirmée peut être annulée.');
        }

        $trip = $reservation->getTrip();
        if ($trip === null || $trip->getStatus() !== Trip::STATUS_PUBLISHED) {
            throw new CancellationNotAllowedException('Le trajet associé n’est plus annulable.');
        }

        $boardingAt = $reservation->getBoardingStop()?->getDepartureAt() ?? $trip->getDepartureTime();
        $secondsBeforeDeparture = $boardingAt->getTimestamp() - $now->getTimestamp();
        $hoursBeforeDeparture = $secondsBeforeDeparture / 3600;

        if ($hoursBeforeDeparture < self::PASSENGER_MIN_CANCEL_HOURS) {
            throw new CancellationNotAllowedException(sprintf(
                'Annulation passager impossible à moins de %d heures du départ.',
                self::PASSENGER_MIN_CANCEL_HOURS
            ));
        }

        if ($hoursBeforeDeparture >= self::PASSENGER_FREE_CANCEL_HOURS) {
            $refund = $reservation->getTotalPrice();
            $paymentStatus = Reservation::PAYMENT_REFUNDED;
        } else {
            $refund = round($reservation->getTotalPrice() * self::PASSENGER_LATE_REFUND_RATE, 2);
            $paymentStatus = Reservation::PAYMENT_PARTIAL_REFUND;
        }

        $reservation
            ->setStatus(Reservation::STATUS_CANCELLED_BY_PASSENGER)
            ->setPaymentStatus($paymentStatus)
            ->setRefundAmount($refund)
            ->setCancelledAt($now)
            ->setCancellationReason($reason ?: 'Annulation par le passager');

        $this->entityManager->flush();

        return $reservation;
    }

    /**
     * Règle d'annulation conducteur :
     * - Annule le trajet complet.
     * - Rembourse 100% de toutes les réservations confirmées.
     * - Incrémente le compteur d'annulations tardives du conducteur si < 24h avec passagers.
     */
    public function cancelTripByDriver(
        Trip $trip,
        User $actor,
        ?string $reason = null,
        ?\DateTimeImmutable $now = null,
    ): Trip {
        $now ??= new \DateTimeImmutable();

        $isAdmin = in_array('ROLE_ADMIN', $actor->getRoles(), true);
        if (!$isAdmin && $trip->getDriver()?->getId() !== $actor->getId()) {
            throw new CancellationNotAllowedException('Seul le conducteur peut annuler ce trajet.');
        }

        if ($trip->getStatus() !== Trip::STATUS_PUBLISHED) {
            throw new CancellationNotAllowedException('Ce trajet est déjà terminé ou annulé.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($trip, $reason, $now): Trip {
            /** @var Trip $lockedTrip */
            $lockedTrip = $this->entityManager->find(Trip::class, $trip->getId(), LockMode::PESSIMISTIC_WRITE) ?? $trip;
            $hoursToDeparture = ($lockedTrip->getDepartureTime()->getTimestamp() - $now->getTimestamp()) / 3600;

            $hadActivePassengers = false;
            foreach ($lockedTrip->getReservations() as $reservation) {
                if ($reservation->getStatus() !== Reservation::STATUS_CONFIRMED) {
                    continue;
                }
                $hadActivePassengers = true;
                $reservation
                    ->setStatus(Reservation::STATUS_CANCELLED_BY_DRIVER)
                    ->setPaymentStatus(Reservation::PAYMENT_REFUNDED)
                    ->setRefundAmount($reservation->getTotalPrice())
                    ->setCancelledAt($now)
                    ->setCancellationReason($reason ?: 'Trajet annulé par le conducteur');
            }

            if ($hadActivePassengers && $hoursToDeparture < self::PASSENGER_FREE_CANCEL_HOURS) {
                $lockedTrip->getDriver()?->incrementLateCancellationsCount();
            }

            $lockedTrip->setStatus(Trip::STATUS_CANCELLED);
            $this->entityManager->flush();

            return $lockedTrip;
        });
    }

    /**
     * Clôture un trajet effectué pour débloquer le dépôt des avis.
     */
    public function completeTrip(Trip $trip, User $actor): Trip
    {
        $isAdmin = in_array('ROLE_ADMIN', $actor->getRoles(), true);
        if (!$isAdmin && $trip->getDriver()?->getId() !== $actor->getId()) {
            throw new BusinessRuleException('Seul le conducteur ou un administrateur peut clôturer ce trajet.');
        }

        if ($trip->getStatus() !== Trip::STATUS_PUBLISHED) {
            throw new BusinessRuleException('Seul un trajet publié peut être marqué comme effectué.');
        }

        $trip->setStatus(Trip::STATUS_COMPLETED);
        foreach ($trip->getReservations() as $reservation) {
            if ($reservation->getStatus() === Reservation::STATUS_CONFIRMED) {
                $reservation->setStatus(Reservation::STATUS_COMPLETED);
            }
        }

        $this->entityManager->flush();

        return $trip;
    }
}
