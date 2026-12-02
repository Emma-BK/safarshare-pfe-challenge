<?php

namespace App\DataFixtures;

use App\Entity\City;
use App\Entity\Reservation;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $citiesData = [
            ['Agadir', 'Souss-Massa', 30.427755, -9.598107],
            ['Essaouira', 'Marrakech-Safi', 31.508492, -9.759504],
            ['Marrakech', 'Marrakech-Safi', 31.629472, -7.981084],
            ['Casablanca', 'Casablanca-Settat', 33.573110, -7.589843],
            ['Rabat', 'Rabat-Salé-Kénitra', 34.020882, -6.841650],
            ['Tanger', 'Tanger-Tétouan-Al Hoceïma', 35.759465, -5.833954],
            ['Fès', 'Fès-Meknès', 34.018125, -5.007845],
            ['Meknès', 'Fès-Meknès', 33.873016, -5.540730],
            ['Taroudant', 'Souss-Massa', 30.470280, -8.876950],
            ['Tiznit', 'Souss-Massa', 29.697420, -9.731620],
        ];

        /** @var array<string, City> $cities */
        $cities = [];
        foreach ($citiesData as [$name, $region, $lat, $lon]) {
            $city = (new City())
                ->setName($name)
                ->setRegion($region)
                ->setLatitude($lat)
                ->setLongitude($lon)
                ->setNominatimDisplayName($name . ', ' . $region . ', Maroc');
            $manager->persist($city);
            $cities[$name] = $city;
        }

        // Utilisateurs de démonstration (mot de passe commun: password123)
        $admin = $this->createUser('admin@safarshare.ma', 'Yassine El Mansouri', '+212 6 61 10 20 30', 'Agadir', 'Administrateur plateforme SafarShare.', ['ROLE_ADMIN'], true);
        $karim = $this->createUser('karim@safarshare.ma', 'Karim Benali', '+212 6 62 45 78 12', 'Agadir', 'Conducteur régulier entre le Souss et Casablanca. Ponctuel et véhicule climatisé.', ['ROLE_USER'], true);
        $salma = $this->createUser('salma@safarshare.ma', 'Salma Idrissi', '+212 6 63 88 19 40', 'Marrakech', 'Ingénieure Data, trajets fréquents Marrakech ↔ Casablanca.', ['ROLE_USER'], true);
        $omar = $this->createUser('omar@safarshare.ma', 'Omar Tazi', '+212 6 64 11 22 33', 'Casablanca', 'Voyages hebdomadaires sur l’axe Atlantique Casa-Rabat-Tanger.', ['ROLE_USER'], true);
        $nadia = $this->createUser('nadia@safarshare.ma', 'Nadia Chraibi', '+212 6 65 90 12 45', 'Essaouira', 'Voyageuse et conductrice occasionnelle sur la côte.', ['ROLE_USER'], false);
        $amine = $this->createUser('amine@safarshare.ma', 'Amine Berrada', '+212 6 67 34 56 78', 'Rabat', 'Étudiant en Master, déplacements réguliers week-end.', ['ROLE_USER'], false);
        $khadija = $this->createUser('khadija@safarshare.ma', 'Khadija Alaoui', '+212 6 68 77 66 55', 'Agadir', 'Passagère régulière Agadir ↔ Marrakech.', ['ROLE_USER'], false);

        foreach ([$admin, $karim, $salma, $omar, $nadia, $amine, $khadija] as $u) {
            $manager->persist($u);
        }

        // Véhicules
        $dacia = (new Vehicle())->setOwner($karim)->setBrand('Dacia')->setModel('Logan')->setYear(2022)->setColor('Gris Platine')->setPlateNumber('12345-A-33')->setSeatsCapacity(3)->setFuelType('diesel')->setComfortLevel('standard');
        $tucson = (new Vehicle())->setOwner($karim)->setBrand('Hyundai')->setModel('Tucson')->setYear(2023)->setColor('Vert Émeraude')->setPlateNumber('54321-B-33')->setSeatsCapacity(4)->setFuelType('hybride')->setComfortLevel('premium');
        $clio = (new Vehicle())->setOwner($salma)->setBrand('Renault')->setModel('Clio 5')->setYear(2023)->setColor('Blanc Nacré')->setPlateNumber('77889-A-26')->setSeatsCapacity(3)->setFuelType('essence')->setComfortLevel('confort');
        $golf = (new Vehicle())->setOwner($omar)->setBrand('Volkswagen')->setModel('Golf 8')->setYear(2024)->setColor('Bleu Nuit')->setPlateNumber('99112-D-1')->setSeatsCapacity(4)->setFuelType('diesel')->setComfortLevel('premium');
        $peugeot = (new Vehicle())->setOwner($nadia)->setBrand('Peugeot')->setModel('208')->setYear(2021)->setColor('Sable')->setPlateNumber('33445-E-26')->setSeatsCapacity(3)->setFuelType('essence')->setComfortLevel('standard');

        foreach ([$dacia, $tucson, $clio, $golf, $peugeot] as $v) {
            $manager->persist($v);
        }

        // 1) Trajet emblématique à venir : Agadir -> Essaouira -> Marrakech -> Casablanca
        $trip1 = $this->createMultiStopTrip(
            driver: $karim,
            vehicle: $tucson,
            departureAt: new \DateTimeImmutable('+2 days 08:00'),
            totalSeats: 3,
            notes: 'Départ devant la gare routière d’Agadir. Climatisation, pause café à Essaouira.',
            stopsSpec: [
                [$cities['Agadir'], 0, 0.0, 0.0],
                [$cities['Essaouira'], 165, 173.0, 75.0],
                [$cities['Marrakech'], 330, 349.0, 150.0],
                [$cities['Casablanca'], 510, 591.0, 240.0],
            ],
        );
        $manager->persist($trip1);

        $t1Stops = $trip1->getOrderedStops();
        // Réservations sur des portions distinctes pour illustrer la gestion par tronçon
        $r1 = (new Reservation())
            ->setTrip($trip1)
            ->setPassenger($nadia)
            ->setBoardingStop($t1Stops[0])
            ->setAlightingStop($t1Stops[1])
            ->setSeatsBooked(2)
            ->setUnitPrice(75.0)
            ->setTotalPrice(150.0)
            ->setStatus(Reservation::STATUS_CONFIRMED)
            ->setPaymentStatus(Reservation::PAYMENT_SIMULATED_PAID);
        $r2 = (new Reservation())
            ->setTrip($trip1)
            ->setPassenger($amine)
            ->setBoardingStop($t1Stops[1])
            ->setAlightingStop($t1Stops[2])
            ->setSeatsBooked(1)
            ->setUnitPrice(75.0)
            ->setTotalPrice(75.0)
            ->setStatus(Reservation::STATUS_CONFIRMED)
            ->setPaymentStatus(Reservation::PAYMENT_SIMULATED_PAID);
        $manager->persist($r1);
        $manager->persist($r2);

        // 2) Marrakech -> Casablanca (direct, à venir)
        $trip2 = $this->createMultiStopTrip(
            driver: $salma,
            vehicle: $clio,
            departureAt: new \DateTimeImmutable('+3 days 09:30'),
            totalSeats: 3,
            notes: 'Autoroute directe, musique douce, bagage cabine accepté.',
            stopsSpec: [
                [$cities['Marrakech'], 0, 0.0, 0.0],
                [$cities['Casablanca'], 165, 242.0, 100.0],
            ],
        );
        $manager->persist($trip2);
        $t2Stops = $trip2->getOrderedStops();
        $r3 = (new Reservation())
            ->setTrip($trip2)
            ->setPassenger($khadija)
            ->setBoardingStop($t2Stops[0])
            ->setAlightingStop($t2Stops[1])
            ->setSeatsBooked(1)
            ->setUnitPrice(100.0)
            ->setTotalPrice(100.0);
        $manager->persist($r3);

        // 3) Agadir -> Taroudant -> Marrakech (à venir)
        $trip3 = $this->createMultiStopTrip(
            driver: $karim,
            vehicle: $dacia,
            departureAt: new \DateTimeImmutable('+4 days 07:30'),
            totalSeats: 3,
            notes: 'Passage par Taroudant et l’autoroute A3.',
            stopsSpec: [
                [$cities['Agadir'], 0, 0.0, 0.0],
                [$cities['Taroudant'], 75, 83.0, 35.0],
                [$cities['Marrakech'], 240, 298.0, 125.0],
            ],
        );
        $manager->persist($trip3);

        // 4) Casablanca -> Rabat -> Tanger (à venir)
        $trip4 = $this->createMultiStopTrip(
            driver: $omar,
            vehicle: $golf,
            departureAt: new \DateTimeImmutable('+1 day 14:00'),
            totalSeats: 4,
            notes: 'Départ Casa-Voyageurs, arrêt Rabat Agdal.',
            stopsSpec: [
                [$cities['Casablanca'], 0, 0.0, 0.0],
                [$cities['Rabat'], 65, 87.0, 40.0],
                [$cities['Tanger'], 225, 338.0, 145.0],
            ],
        );
        $manager->persist($trip4);
        $t4Stops = $trip4->getOrderedStops();
        $r4 = (new Reservation())
            ->setTrip($trip4)
            ->setPassenger($amine)
            ->setBoardingStop($t4Stops[0])
            ->setAlightingStop($t4Stops[2])
            ->setSeatsBooked(2)
            ->setUnitPrice(145.0)
            ->setTotalPrice(290.0);
        $manager->persist($r4);

        // 5) Fès -> Meknès -> Rabat -> Casablanca (à venir)
        $trip5 = $this->createMultiStopTrip(
            driver: $salma,
            vehicle: $clio,
            departureAt: new \DateTimeImmutable('+5 days 10:00'),
            totalSeats: 3,
            notes: 'Axe Fès-Meknès vers l’Atlantique.',
            stopsSpec: [
                [$cities['Fès'], 0, 0.0, 0.0],
                [$cities['Meknès'], 55, 65.0, 30.0],
                [$cities['Rabat'], 155, 204.0, 85.0],
                [$cities['Casablanca'], 220, 291.0, 120.0],
            ],
        );
        $manager->persist($trip5);

        // 6) Agadir -> Tiznit (à venir)
        $trip6 = $this->createMultiStopTrip(
            driver: $nadia,
            vehicle: $peugeot,
            departureAt: new \DateTimeImmutable('+2 days 16:00'),
            totalSeats: 3,
            notes: 'Trajet rapide fin d’après-midi.',
            stopsSpec: [
                [$cities['Agadir'], 0, 0.0, 0.0],
                [$cities['Tiznit'], 85, 96.0, 40.0],
            ],
        );
        $manager->persist($trip6);

        // === TRAJETS PASSÉS EFFECTUÉS (pour historique, avis et analytics) ===
        $past1 = $this->createMultiStopTrip(
            driver: $karim,
            vehicle: $tucson,
            departureAt: new \DateTimeImmutable('-6 days 08:00'),
            totalSeats: 3,
            notes: 'Trajet Agadir → Marrakech effectué sans retard.',
            stopsSpec: [
                [$cities['Agadir'], 0, 0.0, 0.0],
                [$cities['Essaouira'], 165, 173.0, 75.0],
                [$cities['Marrakech'], 330, 349.0, 150.0],
            ],
            status: Trip::STATUS_COMPLETED,
        );
        $manager->persist($past1);
        $p1Stops = $past1->getOrderedStops();

        $pr1 = (new Reservation())
            ->setTrip($past1)
            ->setPassenger($khadija)
            ->setBoardingStop($p1Stops[0])
            ->setAlightingStop($p1Stops[2])
            ->setSeatsBooked(2)
            ->setUnitPrice(150.0)
            ->setTotalPrice(300.0)
            ->setStatus(Reservation::STATUS_COMPLETED)
            ->setCreatedAt(new \DateTimeImmutable('-8 days'));
        $pr2 = (new Reservation())
            ->setTrip($past1)
            ->setPassenger($nadia)
            ->setBoardingStop($p1Stops[0])
            ->setAlightingStop($p1Stops[1])
            ->setSeatsBooked(1)
            ->setUnitPrice(75.0)
            ->setTotalPrice(75.0)
            ->setStatus(Reservation::STATUS_COMPLETED)
            ->setCreatedAt(new \DateTimeImmutable('-7 days'));
        $manager->persist($pr1);
        $manager->persist($pr2);

        $past2 = $this->createMultiStopTrip(
            driver: $salma,
            vehicle: $clio,
            departureAt: new \DateTimeImmutable('-4 days 09:00'),
            totalSeats: 3,
            notes: 'Marrakech → Casablanca.',
            stopsSpec: [
                [$cities['Marrakech'], 0, 0.0, 0.0],
                [$cities['Casablanca'], 165, 242.0, 100.0],
            ],
            status: Trip::STATUS_COMPLETED,
        );
        $manager->persist($past2);
        $p2Stops = $past2->getOrderedStops();
        $pr3 = (new Reservation())
            ->setTrip($past2)
            ->setPassenger($amine)
            ->setBoardingStop($p2Stops[0])
            ->setAlightingStop($p2Stops[1])
            ->setSeatsBooked(2)
            ->setUnitPrice(100.0)
            ->setTotalPrice(200.0)
            ->setStatus(Reservation::STATUS_COMPLETED)
            ->setCreatedAt(new \DateTimeImmutable('-5 days'));
        $pr4 = (new Reservation())
            ->setTrip($past2)
            ->setPassenger($khadija)
            ->setBoardingStop($p2Stops[0])
            ->setAlightingStop($p2Stops[1])
            ->setSeatsBooked(1)
            ->setUnitPrice(100.0)
            ->setTotalPrice(100.0)
            ->setStatus(Reservation::STATUS_CANCELLED_BY_PASSENGER)
            ->setPaymentStatus(Reservation::PAYMENT_REFUNDED)
            ->setRefundAmount(100.0)
            ->setCancelledAt(new \DateTimeImmutable('-5 days'))
            ->setCancellationReason('Changement de programme')
            ->setCreatedAt(new \DateTimeImmutable('-6 days'));
        $manager->persist($pr3);
        $manager->persist($pr4);

        $past3 = $this->createMultiStopTrip(
            driver: $omar,
            vehicle: $golf,
            departureAt: new \DateTimeImmutable('-2 days 15:00'),
            totalSeats: 4,
            notes: 'Casablanca → Rabat → Tanger.',
            stopsSpec: [
                [$cities['Casablanca'], 0, 0.0, 0.0],
                [$cities['Rabat'], 65, 87.0, 40.0],
                [$cities['Tanger'], 225, 338.0, 145.0],
            ],
            status: Trip::STATUS_COMPLETED,
        );
        $manager->persist($past3);
        $p3Stops = $past3->getOrderedStops();
        $pr5 = (new Reservation())
            ->setTrip($past3)
            ->setPassenger($amine)
            ->setBoardingStop($p3Stops[1])
            ->setAlightingStop($p3Stops[2])
            ->setSeatsBooked(2)
            ->setUnitPrice(105.0)
            ->setTotalPrice(210.0)
            ->setStatus(Reservation::STATUS_COMPLETED)
            ->setCreatedAt(new \DateTimeImmutable('-3 days'));
        $manager->persist($pr5);

        // Avis post-trajets
        $rev1 = (new Review())
            ->setTrip($past1)
            ->setReservation($pr1)
            ->setAuthor($khadija)
            ->setTarget($karim)
            ->setRating(5)
            ->setComment('Conducteur très sérieux, véhicule confortable et ponctualité exemplaire sur tout le trajet Agadir-Marrakech.')
            ->setRoleContext(Review::CONTEXT_PASSENGER_TO_DRIVER);
        $rev2 = (new Review())
            ->setTrip($past1)
            ->setReservation($pr2)
            ->setAuthor($nadia)
            ->setTarget($karim)
            ->setRating(5)
            ->setComment('Super accueil pour la portion Agadir → Essaouira !')
            ->setRoleContext(Review::CONTEXT_PASSENGER_TO_DRIVER);
        $rev3 = (new Review())
            ->setTrip($past1)
            ->setReservation($pr1)
            ->setAuthor($karim)
            ->setTarget($khadija)
            ->setRating(5)
            ->setComment('Passagère ponctuelle et très agréable.')
            ->setRoleContext(Review::CONTEXT_DRIVER_TO_PASSENGER);
        $rev4 = (new Review())
            ->setTrip($past2)
            ->setReservation($pr3)
            ->setAuthor($amine)
            ->setTarget($salma)
            ->setRating(4)
            ->setComment('Trajet fluide et agréable jusqu’à Casablanca.')
            ->setRoleContext(Review::CONTEXT_PASSENGER_TO_DRIVER);
        $rev5 = (new Review())
            ->setTrip($past3)
            ->setReservation($pr5)
            ->setAuthor($amine)
            ->setTarget($omar)
            ->setRating(5)
            ->setComment('Conduite souple, voiture très propre.')
            ->setRoleContext(Review::CONTEXT_PASSENGER_TO_DRIVER);

        foreach ([$rev1, $rev2, $rev3, $rev4, $rev5] as $rev) {
            $manager->persist($rev);
        }

        // Mettre à jour les moyennes des profils
        $karim->setAverageRating(5.0)->setReviewsCount(2);
        $salma->setAverageRating(4.0)->setReviewsCount(1);
        $omar->setAverageRating(5.0)->setReviewsCount(1);
        $khadija->setAverageRating(5.0)->setReviewsCount(1);

        $manager->flush();
    }

    /** @param list<string> $roles */
    private function createUser(
        string $email,
        string $fullName,
        string $phone,
        string $city,
        string $bio,
        array $roles,
        bool $verified,
    ): User {
        $user = (new User())
            ->setEmail($email)
            ->setFullName($fullName)
            ->setPhone($phone)
            ->setCity($city)
            ->setBio($bio)
            ->setRoles($roles)
            ->setDriverVerified($verified);

        $user->setPassword($this->passwordHasher->hashPassword($user, 'password123'));

        return $user;
    }

    /**
     * @param list<array{0: City, 1: int, 2: float, 3: float}> $stopsSpec
     */
    private function createMultiStopTrip(
        User $driver,
        Vehicle $vehicle,
        \DateTimeImmutable $departureAt,
        int $totalSeats,
        string $notes,
        array $stopsSpec,
        string $status = Trip::STATUS_PUBLISHED,
    ): Trip {
        $names = array_map(static fn (array $item): string => $item[0]->getName(), $stopsSpec);
        $last = $stopsSpec[array_key_last($stopsSpec)];
        $geometry = array_map(
            static fn (array $item): array => [$item[0]->getLatitude(), $item[0]->getLongitude()],
            $stopsSpec
        );

        $trip = (new Trip())
            ->setDriver($driver)
            ->setVehicle($vehicle)
            ->setTitle(implode(' → ', $names))
            ->setDepartureTime($departureAt)
            ->setTotalSeats($totalSeats)
            ->setTotalDistanceKm($last[2])
            ->setEstimatedDurationMinutes($last[1])
            ->setSuggestedPriceTotal($last[3])
            ->setRouteGeometryJson(json_encode($geometry, JSON_THROW_ON_ERROR))
            ->setNotes($notes)
            ->setStatus($status);

        foreach ($stopsSpec as $order => [$city, $offsetMins, $distKm, $priceMad]) {
            $stop = (new TripStop())
                ->setCity($city)
                ->setStopOrder($order)
                ->setDepartureAt($departureAt->modify(sprintf('+%d minutes', $offsetMins)))
                ->setDistanceFromStartKm($distKm)
                ->setPriceFromStart($priceMad);
            $trip->addStop($stop);
        }

        return $trip;
    }
}
