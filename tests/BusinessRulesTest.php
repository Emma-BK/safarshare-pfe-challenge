<?php

namespace App\Tests;

use App\Entity\City;
use App\Entity\Reservation;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Exception\BusinessRuleException;
use App\Exception\CancellationNotAllowedException;
use App\Exception\InsufficientSeatsException;
use App\Exception\ReviewNotAllowedException;
use App\Exception\TripModificationNotAllowedException;
use App\Service\ReservationManager;
use App\Service\ReviewManager;
use App\Service\TripManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class BusinessRulesTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private ReservationManager $reservationManager;
    private ReviewManager $reviewManager;
    private TripManager $tripManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->reservationManager = $container->get(ReservationManager::class);
        $this->reviewManager = $container->get(ReviewManager::class);
        $this->tripManager = $container->get(TripManager::class);

        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    public function testSegmentSeatAvailabilityAndOverbookingPrevention(): void
    {
        [$driver, $trip, $stops] = $this->createSampleTrip(seats: 3);
        $passA = $this->createUser('a@test.ma', 'Passager A');
        $passB = $this->createUser('b@test.ma', 'Passager B');
        $passC = $this->createUser('c@test.ma', 'Passager C');
        $this->em->flush();

        // A réserve Agadir -> Essaouira : 2 places
        $this->reservationManager->createReservation($trip, $passA, $stops[0], $stops[1], 2);
        // B réserve Essaouira -> Marrakech : 2 places
        $this->reservationManager->createReservation($trip, $passB, $stops[1], $stops[2], 2);

        $this->assertSame(1, $this->reservationManager->computeAvailableSeatsLocked($trip, 0, 1));
        $this->assertSame(1, $this->reservationManager->computeAvailableSeatsLocked($trip, 1, 2));
        $this->assertSame(1, $this->reservationManager->computeAvailableSeatsLocked($trip, 0, 2));

        // C réserve la 1 place restante sur Agadir -> Marrakech : doit réussir
        $resC = $this->reservationManager->createReservation($trip, $passC, $stops[0], $stops[2], 1);
        $this->assertSame(150.0, $resC->getTotalPrice());
        $this->assertSame(0, $this->reservationManager->computeAvailableSeatsLocked($trip, 0, 2));

        // Le conducteur ne peut pas réserver son propre trajet
        try {
            $this->reservationManager->createReservation($trip, $driver, $stops[0], $stops[1], 1);
            $this->fail('Le conducteur ne devrait pas pouvoir réserver son propre trajet.');
        } catch (BusinessRuleException) {
            $this->addToAssertionCount(1);
        }

        // C tente une nouvelle réservation de 2 places alors qu'il reste 0 place : doit échouer
        $this->expectException(InsufficientSeatsException::class);
        $this->reservationManager->createReservation($trip, $passC, $stops[0], $stops[2], 2);
    }

    public function testPassengerCancellationRules(): void
    {
        [, $trip, $stops] = $this->createSampleTrip(seats: 3, departureModifier: '+48 hours');
        $pass = $this->createUser('p@test.ma', 'Passager');
        $this->em->flush();

        // >= 24h : remboursement 100%
        $res1 = $this->reservationManager->createReservation($trip, $pass, $stops[0], $stops[1], 1);
        $this->reservationManager->cancelByPassenger($res1, $pass, 'Imprévu', new \DateTimeImmutable('+1 hour'));
        $this->assertSame(Reservation::STATUS_CANCELLED_BY_PASSENGER, $res1->getStatus());
        $this->assertSame(Reservation::PAYMENT_REFUNDED, $res1->getPaymentStatus());
        $this->assertSame(75.0, $res1->getRefundAmount());

        // Entre 2h et 24h : remboursement 70%
        $res2 = $this->reservationManager->createReservation($trip, $pass, $stops[0], $stops[1], 1);
        $nearlyDeparture = $stops[0]->getDepartureAt()->modify('-10 hours');
        $this->reservationManager->cancelByPassenger($res2, $pass, 'Retard', $nearlyDeparture);
        $this->assertSame(Reservation::PAYMENT_PARTIAL_REFUND, $res2->getPaymentStatus());
        $this->assertSame(52.5, $res2->getRefundAmount());

        // < 2h : refusé
        $res3 = $this->reservationManager->createReservation($trip, $pass, $stops[0], $stops[1], 1);
        $tooLate = $stops[0]->getDepartureAt()->modify('-1 hour');
        $this->expectException(CancellationNotAllowedException::class);
        $this->reservationManager->cancelByPassenger($res3, $pass, 'Trop tard', $tooLate);
    }

    public function testDriverCancellationRefundsAllPassengersAndTracksLateCancel(): void
    {
        [$driver, $trip, $stops] = $this->createSampleTrip(seats: 3, departureModifier: '+6 hours');
        $pass = $this->createUser('p2@test.ma', 'Passager 2');
        $this->em->flush();

        $res = $this->reservationManager->createReservation($trip, $pass, $stops[0], $stops[2], 2);
        $this->reservationManager->cancelTripByDriver($trip, $driver, 'Panne');

        $this->assertSame(Trip::STATUS_CANCELLED, $trip->getStatus());
        $this->assertSame(Reservation::STATUS_CANCELLED_BY_DRIVER, $res->getStatus());
        $this->assertSame(Reservation::PAYMENT_REFUNDED, $res->getPaymentStatus());
        $this->assertSame(300.0, $res->getRefundAmount());
        $this->assertSame(1, $driver->getLateCancellationsCount());
    }

    public function testReviewsOnlyAllowedAfterCompletedTripAndNoDuplicates(): void
    {
        [$driver, $trip, $stops] = $this->createSampleTrip(seats: 3);
        $pass = $this->createUser('p3@test.ma', 'Passager 3');
        $this->em->flush();

        $res = $this->reservationManager->createReservation($trip, $pass, $stops[0], $stops[1], 1);

        // Impossible tant que le trajet est PUBLISHED
        try {
            $this->reviewManager->submitReview($res, $pass, 5, 'Super');
            $this->fail('Un avis avant la fin du trajet aurait dû être refusé.');
        } catch (ReviewNotAllowedException) {
            $this->addToAssertionCount(1);
        }

        // Clôture du trajet
        $this->reservationManager->completeTrip($trip, $driver);
        $review = $this->reviewManager->submitReview($res, $pass, 5, 'Très ponctuel');
        $this->assertSame(5, $review->getRating());
        $this->assertSame(5.0, $driver->getAverageRating());
        $this->assertSame(1, $driver->getReviewsCount());

        // Doublon interdit
        $this->expectException(ReviewNotAllowedException::class);
        $this->reviewManager->submitReview($res, $pass, 4, 'Doublon');
    }

    public function testTripModificationBlockedWhenActiveReservationsExist(): void
    {
        [, $trip, $stops] = $this->createSampleTrip(seats: 3);
        $pass = $this->createUser('p4@test.ma', 'Passager 4');
        $this->em->flush();

        $this->tripManager->assertCanModifyRouteOrSchedule($trip);
        $this->reservationManager->createReservation($trip, $pass, $stops[0], $stops[1], 1);

        $this->expectException(TripModificationNotAllowedException::class);
        $this->tripManager->assertCanModifyRouteOrSchedule($trip);
    }

    private function createUser(string $email, string $name): User
    {
        $user = (new User())
            ->setEmail($email)
            ->setFullName($name)
            ->setPassword('hashed_pw');
        $this->em->persist($user);

        return $user;
    }

    /** @return array{0: User, 1: Trip, 2: list<TripStop>} */
    private function createSampleTrip(int $seats = 3, string $departureModifier = '+2 days'): array
    {
        $driver = $this->createUser('driver_' . uniqid() . '@test.ma', 'Karim');
        $agadir = (new City())->setName('Agadir_' . uniqid())->setRegion('Souss')->setLatitude(30.42)->setLongitude(-9.59);
        $essaouira = (new City())->setName('Essaouira_' . uniqid())->setRegion('Safi')->setLatitude(31.50)->setLongitude(-9.75);
        $marrakech = (new City())->setName('Marrakech_' . uniqid())->setRegion('Marrakech')->setLatitude(31.62)->setLongitude(-7.98);
        $vehicle = (new Vehicle())
            ->setOwner($driver)
            ->setBrand('Dacia')
            ->setModel('Logan')
            ->setYear(2023)
            ->setColor('Gris')
            ->setPlateNumber('PL-' . uniqid())
            ->setSeatsCapacity($seats);

        $dep = new \DateTimeImmutable($departureModifier);
        $trip = (new Trip())
            ->setDriver($driver)
            ->setVehicle($vehicle)
            ->setTitle('Agadir → Essaouira → Marrakech')
            ->setDepartureTime($dep)
            ->setTotalSeats($seats)
            ->setTotalDistanceKm(349.0)
            ->setEstimatedDurationMinutes(330);

        $s0 = (new TripStop())->setCity($agadir)->setStopOrder(0)->setDepartureAt($dep)->setDistanceFromStartKm(0)->setPriceFromStart(0);
        $s1 = (new TripStop())->setCity($essaouira)->setStopOrder(1)->setDepartureAt($dep->modify('+165 minutes'))->setDistanceFromStartKm(173)->setPriceFromStart(75);
        $s2 = (new TripStop())->setCity($marrakech)->setStopOrder(2)->setDepartureAt($dep->modify('+330 minutes'))->setDistanceFromStartKm(349)->setPriceFromStart(150);
        $trip->addStop($s0)->addStop($s1)->addStop($s2);

        foreach ([$agadir, $essaouira, $marrakech, $vehicle, $trip] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();

        return [$driver, $trip, [$s0, $s1, $s2]];
    }
}
