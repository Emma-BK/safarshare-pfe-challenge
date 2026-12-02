<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\User;
use App\Exception\ReviewNotAllowedException;
use App\Repository\ReviewRepository;
use Doctrine\ORM\EntityManagerInterface;

class ReviewManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewRepository $reviewRepository,
    ) {
    }

    /**
     * Autorise un avis uniquement après un trajet COMPLETED, pour une réservation COMPLETED,
     * et sans doublon pour le couple (réservation, auteur).
     */
    public function submitReview(Reservation $reservation, User $author, int $rating, ?string $comment = null): Review
    {
        $trip = $reservation->getTrip();
        if ($trip === null || $trip->getStatus() !== Trip::STATUS_COMPLETED) {
            throw new ReviewNotAllowedException('Un avis ne peut être déposé qu’après la réalisation effective du trajet.');
        }

        if ($reservation->getStatus() !== Reservation::STATUS_COMPLETED) {
            throw new ReviewNotAllowedException('Impossible de laisser un avis sur une réservation annulée ou non terminée.');
        }

        if ($rating < 1 || $rating > 5) {
            throw new ReviewNotAllowedException('La note doit être comprise entre 1 et 5 étoiles.');
        }

        $driver = $trip->getDriver();
        $passenger = $reservation->getPassenger();
        if ($driver === null || $passenger === null) {
            throw new ReviewNotAllowedException('Participants introuvables pour cette réservation.');
        }

        if ($author->getId() === $passenger->getId()) {
            $roleContext = Review::CONTEXT_PASSENGER_TO_DRIVER;
            $target = $driver;
        } elseif ($author->getId() === $driver->getId()) {
            $roleContext = Review::CONTEXT_DRIVER_TO_PASSENGER;
            $target = $passenger;
        } else {
            throw new ReviewNotAllowedException('Seuls les participants de cette réservation peuvent déposer un avis.');
        }

        $existing = $this->reviewRepository->findOneBy([
            'reservation' => $reservation,
            'author' => $author,
        ]);
        if ($existing !== null) {
            throw new ReviewNotAllowedException('Vous avez déjà déposé un avis pour cette réservation.');
        }

        $review = (new Review())
            ->setTrip($trip)
            ->setReservation($reservation)
            ->setAuthor($author)
            ->setTarget($target)
            ->setRating($rating)
            ->setComment($comment !== null ? trim($comment) : null)
            ->setRoleContext($roleContext);

        $this->entityManager->persist($review);
        $this->entityManager->flush();

        $this->recalculateUserRating($target);

        return $review;
    }

    public function recalculateUserRating(User $user): void
    {
        $stats = $this->reviewRepository->createQueryBuilder('rev')
            ->select('COUNT(rev.id) as cnt', 'AVG(rev.rating) as avgRating')
            ->where('rev.target = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleResult();

        $count = (int) ($stats['cnt'] ?? 0);
        $avg = $count > 0 ? (float) ($stats['avgRating'] ?? 0.0) : 0.0;

        $user->setReviewsCount($count);
        $user->setAverageRating(round($avg, 2));
        $this->entityManager->flush();
    }
}
