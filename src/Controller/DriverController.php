<?php

namespace App\Controller;

use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\TripRepository;
use App\Repository\VehicleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class DriverController extends AbstractController
{
    #[Route('/driver/dashboard', name: 'app_driver_dashboard', methods: ['GET'])]
    public function dashboard(
        TripRepository $tripRepository,
        VehicleRepository $vehicleRepository,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $trips = $tripRepository->findBy(['driver' => $user], ['departureTime' => 'DESC']);
        $vehicles = $vehicleRepository->findBy(['owner' => $user], ['id' => 'DESC']);

        $totalSimulatedEarnings = 0.0;
        $totalPassengers = 0;
        foreach ($trips as $trip) {
            if ($trip->getStatus() === Trip::STATUS_CANCELLED) {
                continue;
            }
            foreach ($trip->getReservations() as $res) {
                if ($res->isOccupyingSeats()) {
                    $totalSimulatedEarnings += $res->getTotalPrice();
                    $totalPassengers += $res->getSeatsBooked();
                }
            }
        }

        return $this->render('driver/dashboard.html.twig', [
            'trips' => $trips,
            'vehicles' => $vehicles,
            'totalEarnings' => round($totalSimulatedEarnings, 2),
            'totalPassengers' => $totalPassengers,
        ]);
    }

    #[Route('/vehicles', name: 'app_vehicles_index', methods: ['GET', 'POST'])]
    public function vehicles(
        Request $request,
        VehicleRepository $vehicleRepository,
        ValidatorInterface $validator,
        EntityManagerInterface $entityManager,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $errors = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('add_vehicle', (string) $request->request->get('_csrf_token'))) {
                $errors[] = 'Jeton CSRF invalide.';
            } else {
                $plate = mb_strtoupper(trim((string) $request->request->get('plate_number', '')));
                if ($plate !== '' && $vehicleRepository->findOneBy(['plateNumber' => $plate]) !== null) {
                    $errors[] = 'Cette plaque d’immatriculation est déjà enregistrée.';
                } else {
                    $vehicle = (new Vehicle())
                        ->setOwner($user)
                        ->setBrand((string) $request->request->get('brand', ''))
                        ->setModel((string) $request->request->get('model', ''))
                        ->setYear($request->request->getInt('year', 2022))
                        ->setColor((string) $request->request->get('color', ''))
                        ->setPlateNumber($plate)
                        ->setSeatsCapacity($request->request->getInt('seats_capacity', 3))
                        ->setFuelType((string) $request->request->get('fuel_type', 'diesel'))
                        ->setComfortLevel((string) $request->request->get('comfort_level', 'confort'));

                    $violations = $validator->validate($vehicle);
                    if (count($violations) > 0) {
                        foreach ($violations as $violation) {
                            $errors[] = $violation->getMessage();
                        }
                    } else {
                        $entityManager->persist($vehicle);
                        $entityManager->flush();
                        $this->addFlash('success', sprintf('Véhicule %s ajouté à votre garage !', (string) $vehicle));

                        return $this->redirectToRoute('app_vehicles_index');
                    }
                }
            }
        }

        $vehicles = $vehicleRepository->findBy(['owner' => $user], ['id' => 'DESC']);

        return $this->render('driver/vehicles.html.twig', [
            'vehicles' => $vehicles,
            'errors' => $errors,
            'fuelTypes' => Vehicle::FUEL_TYPES,
            'comfortLevels' => Vehicle::COMFORT_LEVELS,
        ]);
    }

    #[Route('/vehicles/{id<\d+>}/delete', name: 'app_vehicle_delete', methods: ['POST'])]
    public function deleteVehicle(
        Vehicle $vehicle,
        Request $request,
        TripRepository $tripRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$this->isCsrfTokenValid('delete_vehicle_' . $vehicle->getId(), (string) $request->request->get('_csrf_token'))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_vehicles_index');
        }

        /** @var User $user */
        $user = $this->getUser();
        if ($vehicle->getOwner()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if ($tripRepository->count(['vehicle' => $vehicle]) > 0) {
            $this->addFlash('error', 'Impossible de supprimer ce véhicule car il est associé à au moins un trajet.');

            return $this->redirectToRoute('app_vehicles_index');
        }

        $entityManager->remove($vehicle);
        $entityManager->flush();
        $this->addFlash('info', 'Véhicule supprimé.');

        return $this->redirectToRoute('app_vehicles_index');
    }
}
