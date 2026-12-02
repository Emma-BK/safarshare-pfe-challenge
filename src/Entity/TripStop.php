<?php

namespace App\Entity;

use App\Repository\TripStopRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TripStopRepository::class)]
#[ORM\Table(name: 'trip_stops')]
#[ORM\UniqueConstraint(name: 'UNIQ_TRIP_STOP_ORDER', fields: ['trip', 'stopOrder'])]
class TripStop
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'stops')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Trip $trip = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?City $city = null;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $stopOrder = 0;

    #[ORM\Column]
    private \DateTimeImmutable $departureAt;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private float $distanceFromStartKm = 0.0;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private float $priceFromStart = 0.0;

    public function __construct()
    {
        $this->departureAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return sprintf('%s (#%d)', $this->city?->getName() ?? 'Étape', $this->stopOrder);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrip(): ?Trip
    {
        return $this->trip;
    }

    public function setTrip(?Trip $trip): static
    {
        $this->trip = $trip;

        return $this;
    }

    public function getCity(): ?City
    {
        return $this->city;
    }

    public function setCity(?City $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getStopOrder(): int
    {
        return $this->stopOrder;
    }

    public function setStopOrder(int $stopOrder): static
    {
        $this->stopOrder = $stopOrder;

        return $this;
    }

    public function getDepartureAt(): \DateTimeImmutable
    {
        return $this->departureAt;
    }

    public function setDepartureAt(\DateTimeImmutable $departureAt): static
    {
        $this->departureAt = $departureAt;

        return $this;
    }

    public function getDistanceFromStartKm(): float
    {
        return $this->distanceFromStartKm;
    }

    public function setDistanceFromStartKm(float $distanceFromStartKm): static
    {
        $this->distanceFromStartKm = round($distanceFromStartKm, 2);

        return $this;
    }

    public function getPriceFromStart(): float
    {
        return $this->priceFromStart;
    }

    public function setPriceFromStart(float $priceFromStart): static
    {
        $this->priceFromStart = round($priceFromStart, 2);

        return $this;
    }
}
