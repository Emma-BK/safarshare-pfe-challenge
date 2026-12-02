<?php

namespace App\Controller;

use App\Repository\CityRepository;
use App\Repository\TripRepository;
use App\Service\AnalyticsService;
use App\Service\MlPredictionClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(
        CityRepository $cityRepository,
        TripRepository $tripRepository,
        AnalyticsService $analyticsService,
    ): Response {
        $cities = $cityRepository->findAllOrdered();
        $upcomingTrips = $tripRepository->findUpcomingPublished(6);
        $metrics = $analyticsService->getDashboardMetrics();

        return $this->render('home/index.html.twig', [
            'cities' => $cities,
            'upcomingTrips' => $upcomingTrips,
            'kpis' => $metrics['kpis'],
        ]);
    }

    #[Route('/trips/search', name: 'app_trip_search')]
    public function search(
        Request $request,
        CityRepository $cityRepository,
        TripRepository $tripRepository,
        MlPredictionClient $mlClient,
    ): Response {
        $cities = $cityRepository->findAllOrdered();
        $originId = $request->query->getInt('origin', 0);
        $destId = $request->query->getInt('destination', 0);
        $dateStr = trim((string) $request->query->get('date', ''));
        $seats = max(1, $request->query->getInt('seats', 1));
        $sort = (string) $request->query->get('sort', 'recommended');

        $originCity = $originId > 0 ? $cityRepository->find($originId) : null;
        $destCity = $destId > 0 ? $cityRepository->find($destId) : null;
        $date = null;
        if ($dateStr !== '') {
            try {
                $date = new \DateTimeImmutable($dateStr);
            } catch (\Throwable) {
                $date = null;
            }
        }

        $candidates = $tripRepository->searchMatchingSegments($originCity, $destCity, $date, $seats);
        $ranked = $mlClient->rankRecommendations($candidates, $seats);

        if ($sort === 'price') {
            usort($ranked, static fn (array $a, array $b): int => $a['segmentPrice'] <=> $b['segmentPrice']);
        } elseif ($sort === 'departure') {
            usort($ranked, static fn (array $a, array $b): int => $a['boardingStop']->getDepartureAt() <=> $b['boardingStop']->getDepartureAt());
        }

        $demandForecast = null;
        if ($originCity !== null && $destCity !== null) {
            $approxDist = 220.0;
            if ($ranked !== []) {
                $first = $ranked[0];
                $approxDist = max(20.0, $first['alightingStop']->getDistanceFromStartKm() - $first['boardingStop']->getDistanceFromStartKm());
            }
            $demandForecast = $mlClient->predictDemand(
                $originCity->getName(),
                $destCity->getName(),
                $date ?? new \DateTimeImmutable('next friday 09:00'),
                $approxDist
            );
        }

        return $this->render('trip/search.html.twig', [
            'cities' => $cities,
            'results' => $ranked,
            'originCity' => $originCity,
            'destCity' => $destCity,
            'dateStr' => $dateStr,
            'seats' => $seats,
            'sort' => $sort,
            'demandForecast' => $demandForecast,
        ]);
    }
}
