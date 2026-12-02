<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création du schéma initial SafarShare (users, vehicles, cities, trips, trip_stops, reservations, reviews)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE users (
            id INT AUTO_INCREMENT NOT NULL,
            email VARCHAR(180) NOT NULL,
            roles JSON NOT NULL,
            password VARCHAR(255) NOT NULL,
            full_name VARCHAR(120) NOT NULL,
            phone VARCHAR(30) DEFAULT NULL,
            city VARCHAR(100) DEFAULT NULL,
            bio LONGTEXT DEFAULT NULL,
            driver_verified TINYINT(1) NOT NULL,
            late_cancellations_count INT NOT NULL,
            average_rating DOUBLE PRECISION NOT NULL,
            reviews_count INT NOT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            UNIQUE INDEX UNIQ_USERS_EMAIL (email),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('CREATE TABLE cities (
            id INT AUTO_INCREMENT NOT NULL,
            name VARCHAR(120) NOT NULL,
            region VARCHAR(120) NOT NULL,
            latitude DOUBLE PRECISION NOT NULL,
            longitude DOUBLE PRECISION NOT NULL,
            nominatim_display_name VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            UNIQUE INDEX UNIQ_CITIES_NAME (name),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('CREATE TABLE vehicles (
            id INT AUTO_INCREMENT NOT NULL,
            owner_id INT NOT NULL,
            brand VARCHAR(60) NOT NULL,
            model VARCHAR(60) NOT NULL,
            year INT NOT NULL,
            color VARCHAR(40) NOT NULL,
            plate_number VARCHAR(30) NOT NULL,
            seats_capacity INT NOT NULL,
            fuel_type VARCHAR(20) NOT NULL,
            comfort_level VARCHAR(20) NOT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            UNIQUE INDEX UNIQ_VEHICLES_PLATE (plate_number),
            INDEX IDX_1FCE69FA7E3C61F9 (owner_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_VEHICLES_OWNER FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('CREATE TABLE trips (
            id INT AUTO_INCREMENT NOT NULL,
            driver_id INT NOT NULL,
            vehicle_id INT NOT NULL,
            title VARCHAR(180) NOT NULL,
            departure_time DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            total_seats INT NOT NULL,
            suggested_price_total DOUBLE PRECISION NOT NULL,
            total_distance_km DOUBLE PRECISION NOT NULL,
            estimated_duration_minutes INT NOT NULL,
            route_geometry_json LONGTEXT DEFAULT NULL,
            status VARCHAR(20) NOT NULL,
            notes LONGTEXT DEFAULT NULL,
            luggage_allowed TINYINT(1) NOT NULL,
            smoking_allowed TINYINT(1) NOT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            INDEX IDX_TRIPS_DRIVER (driver_id),
            INDEX IDX_TRIPS_VEHICLE (vehicle_id),
            INDEX IDX_TRIPS_DEPARTURE_STATUS (departure_time, status),
            PRIMARY KEY(id),
            CONSTRAINT FK_TRIPS_DRIVER FOREIGN KEY (driver_id) REFERENCES users (id),
            CONSTRAINT FK_TRIPS_VEHICLE FOREIGN KEY (vehicle_id) REFERENCES vehicles (id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('CREATE TABLE trip_stops (
            id INT AUTO_INCREMENT NOT NULL,
            trip_id INT NOT NULL,
            city_id INT NOT NULL,
            stop_order INT NOT NULL,
            departure_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            distance_from_start_km DOUBLE PRECISION NOT NULL,
            price_from_start DOUBLE PRECISION NOT NULL,
            INDEX IDX_TRIP_STOPS_TRIP (trip_id),
            INDEX IDX_TRIP_STOPS_CITY (city_id),
            UNIQUE INDEX UNIQ_TRIP_STOP_ORDER (trip_id, stop_order),
            PRIMARY KEY(id),
            CONSTRAINT FK_TRIP_STOPS_TRIP FOREIGN KEY (trip_id) REFERENCES trips (id) ON DELETE CASCADE,
            CONSTRAINT FK_TRIP_STOPS_CITY FOREIGN KEY (city_id) REFERENCES cities (id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('CREATE TABLE reservations (
            id INT AUTO_INCREMENT NOT NULL,
            trip_id INT NOT NULL,
            passenger_id INT NOT NULL,
            boarding_stop_id INT NOT NULL,
            alighting_stop_id INT NOT NULL,
            seats_booked INT NOT NULL,
            unit_price DOUBLE PRECISION NOT NULL,
            total_price DOUBLE PRECISION NOT NULL,
            status VARCHAR(30) NOT NULL,
            payment_status VARCHAR(30) NOT NULL,
            payment_reference VARCHAR(64) NOT NULL,
            refund_amount DOUBLE PRECISION NOT NULL,
            cancellation_reason VARCHAR(255) DEFAULT NULL,
            cancelled_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            INDEX IDX_RES_TRIP (trip_id),
            INDEX IDX_RES_PASSENGER (passenger_id),
            INDEX IDX_RES_BOARDING (boarding_stop_id),
            INDEX IDX_RES_ALIGHTING (alighting_stop_id),
            INDEX IDX_RESERVATIONS_STATUS (status),
            PRIMARY KEY(id),
            CONSTRAINT FK_RES_TRIP FOREIGN KEY (trip_id) REFERENCES trips (id) ON DELETE CASCADE,
            CONSTRAINT FK_RES_PASSENGER FOREIGN KEY (passenger_id) REFERENCES users (id),
            CONSTRAINT FK_RES_BOARDING FOREIGN KEY (boarding_stop_id) REFERENCES trip_stops (id),
            CONSTRAINT FK_RES_ALIGHTING FOREIGN KEY (alighting_stop_id) REFERENCES trip_stops (id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('CREATE TABLE reviews (
            id INT AUTO_INCREMENT NOT NULL,
            trip_id INT NOT NULL,
            reservation_id INT NOT NULL,
            author_id INT NOT NULL,
            target_id INT NOT NULL,
            rating INT NOT NULL,
            comment LONGTEXT DEFAULT NULL,
            role_context VARCHAR(30) NOT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            INDEX IDX_REV_TRIP (trip_id),
            INDEX IDX_REV_RES (reservation_id),
            INDEX IDX_REV_AUTHOR (author_id),
            INDEX IDX_REV_TARGET (target_id),
            UNIQUE INDEX UNIQ_REVIEW_RESERVATION_AUTHOR (reservation_id, author_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_REV_TRIP FOREIGN KEY (trip_id) REFERENCES trips (id) ON DELETE CASCADE,
            CONSTRAINT FK_REV_RES FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE,
            CONSTRAINT FK_REV_AUTHOR FOREIGN KEY (author_id) REFERENCES users (id),
            CONSTRAINT FK_REV_TARGET FOREIGN KEY (target_id) REFERENCES users (id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE reviews');
        $this->addSql('DROP TABLE reservations');
        $this->addSql('DROP TABLE trip_stops');
        $this->addSql('DROP TABLE trips');
        $this->addSql('DROP TABLE vehicles');
        $this->addSql('DROP TABLE cities');
        $this->addSql('DROP TABLE users');
    }
}
