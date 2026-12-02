<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\ReviewRepository;
use App\Repository\TripRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ProfileController extends AbstractController
{
    #[Route('/users/{id<\d+>}', name: 'app_user_profile', methods: ['GET'])]
    public function show(
        User $user,
        ReviewRepository $reviewRepository,
        TripRepository $tripRepository,
    ): Response {
        $reviews = $reviewRepository->findBy(['target' => $user], ['createdAt' => 'DESC']);
        $trips = $tripRepository->findBy(['driver' => $user], ['departureTime' => 'DESC'], 6);

        return $this->render('profile/show.html.twig', [
            'profileUser' => $user,
            'reviews' => $reviews,
            'trips' => $trips,
        ]);
    }
}
