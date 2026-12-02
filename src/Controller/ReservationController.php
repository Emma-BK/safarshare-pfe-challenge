<?php

namespace App\Controller;

use App\Entity\Reservation;
use App\Entity\User;
use App\Exception\BusinessRuleException;
use App\Repository\ReservationRepository;
use App\Service\ReservationManager;
use App\Service\ReviewManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/reservations')]
class ReservationController extends AbstractController
{
    #[Route('', name: 'app_reservations_my', methods: ['GET'])]
    public function myReservations(ReservationRepository $reservationRepository): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $reservations = $reservationRepository->findBy(['passenger' => $user], ['createdAt' => 'DESC']);

        return $this->render('reservation/index.html.twig', [
            'reservations' => $reservations,
        ]);
    }

    #[Route('/{id<\d+>}/cancel', name: 'app_reservation_cancel', methods: ['POST'])]
    public function cancel(
        Reservation $reservation,
        Request $request,
        ReservationManager $reservationManager,
    ): Response {
        if (!$this->isCsrfTokenValid('cancel_res_' . $reservation->getId(), (string) $request->request->get('_csrf_token'))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_reservations_my');
        }

        /** @var User $user */
        $user = $this->getUser();
        $reason = trim((string) $request->request->get('reason', ''));

        try {
            $updated = $reservationManager->cancelByPassenger($reservation, $user, $reason !== '' ? $reason : null);
            $this->addFlash('info', sprintf(
                'Réservation #%d annulée. Remboursement simulé : %.2f MAD (%s).',
                $updated->getId(),
                $updated->getRefundAmount(),
                $updated->getPaymentStatus() === Reservation::PAYMENT_REFUNDED ? '100%' : '70% après pénalité'
            ));
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_reservations_my');
    }

    #[Route('/{id<\d+>}/review', name: 'app_reservation_review', methods: ['POST'])]
    public function review(
        Reservation $reservation,
        Request $request,
        ReviewManager $reviewManager,
    ): Response {
        if (!$this->isCsrfTokenValid('review_res_' . $reservation->getId(), (string) $request->request->get('_csrf_token'))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');

            return $this->redirectBack($request);
        }

        /** @var User $user */
        $user = $this->getUser();
        $rating = $request->request->getInt('rating', 5);
        $comment = trim((string) $request->request->get('comment', ''));

        try {
            $reviewManager->submitReview($reservation, $user, $rating, $comment !== '' ? $comment : null);
            $this->addFlash('success', 'Merci ! Votre avis a été publié et la note moyenne a été mise à jour.');
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectBack($request);
    }

    private function redirectBack(Request $request): Response
    {
        $referer = $request->headers->get('referer');
        if ($referer !== null && str_starts_with($referer, $request->getSchemeAndHttpHost())) {
            return $this->redirect($referer);
        }

        return $this->redirectToRoute('app_reservations_my');
    }
}
