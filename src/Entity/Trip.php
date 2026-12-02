<?php

namespace App\Entity;

use App\Repository\TripRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TripRepository::class)]
#[ORM\Table(name: 'trips')]
#[ORM\Index(name: 'IDX_TRIPS_DEPARTURE_STATUS', columns: ['departure_time', 'status'])]
class Trip
{
    public const STATUS_PUBLISHED = 'PUBLISHED';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_CANCELLED = 'CANCELLED';

    public const STATUSES = [
        self::STATUS_PUBLISHED,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'drivenTrips')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $driver = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Vehicle $vehicle = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    private string $title = '';

    #[ORM\Column]
    private \DateTimeImmutable $departureTime;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 8)]
    private int $totalSeats = 3;

    #[ORM\Column]
    private float $suggestedPriceTotal = 0.0;

    #[ORM\Column]
    private float $totalDistanceKm = 0.0;

    #[ORM\Column]
    private int $estimatedDurationMinutes = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $routeGeometryJson = null;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: self::STATUSES)]
    private string $status = self::STATUS_PUBLISHED;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column]
    private bool $luggageAllowed = true;

    #[ORM\Column]
    private bool $smokingAllowed = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, TripStop> */
    #[ORM\OneToMany(targetEntity: TripStop::class, mappedBy: 'trip', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['stopOrder' => 'ASC'])]
    private Collection $stops;

    /** @var Collection<int, Reservation> */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'trip')]
    private Collection $reservations;

    public function __construct()
    {
        $this->departureTime = new \DateTimeImmutable('+1 day');
        $this->createdAt = new \DateTimeImmutable();
        $this->stops = new ArrayCollection();
        $this->reservations = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->title ?: ('Trajet #' . $this->id);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDriver(): ?User
    {
        return $this->driver;
    }

    public function setDriver(?User $driver): static
    {
        $this->driver = $driver;

        return $this;
    }

    public function getVehicle(): ?Vehicle
    {
        return $this->vehicle;
    }

    public function setVehicle(?Vehicle $vehicle): static
    {
        $this->vehicle = $vehicle;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = trim($title);

        return $this;
    }

    public function getDepartureTime(): \DateTimeImmutable
    {
        return $this->departureTime;
    }

    public function setDepartureTime(\DateTimeImmutable $departureTime): static
    {
        $this->departureTime = $departureTime;

        return $this;
    }

    public function getTotalSeats(): int
    {
        return $this->totalSeats;
    }

    public function setTotalSeats(int $totalSeats): static
    {
        $this->totalSeats = $totalSeats;

        return $this;
    }

    public function getSuggestedPriceTotal(): float
    {
        return $this->suggestedPriceTotal;
    }

    public function setSuggestedPriceTotal(float $suggestedPriceTotal): static
    {
        $this->suggestedPriceTotal = round($suggestedPriceTotal, 2);

        return $this;
    }

    public function getTotalDistanceKm(): float
    {
        return $this->totalDistanceKm;
    }

    public function setTotalDistanceKm(float $totalDistanceKm): static
    {
        $this->totalDistanceKm = round($totalDistanceKm, 2);

        return $this;
    }

    public function getEstimatedDurationMinutes(): int
    {
        return $this->estimatedDurationMinutes;
    }

    public function setEstimatedDurationMinutes(int $estimatedDurationMinutes): static
    {
        $this->estimatedDurationMinutes = $estimatedDurationMinutes;

        return $this;
    }

    public function getRouteGeometryJson(): ?string
    {
        return $this->routeGeometryJson;
    }

    public function setRouteGeometryJson(?string $routeGeometryJson): static
    {
        $this->routeGeometryJson = $routeGeometryJson;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function isLuggageAllowed(): bool
    {
        return $this->luggageAllowed;
    }

    public function setLuggageAllowed(bool $luggageAllowed): static
    {
        $this->luggageAllowed = $luggageAllowed;

        return $this;
    }

    public function isSmokingAllowed(): bool
    {
        return $this->smokingAllowed;
    }

    public function setSmokingAllowed(bool $smokingAllowed): static
    {
        $this->smokingAllowed = $smokingAllowed;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    /** @return Collection<int, TripStop> */
    public function getStops(): Collection
    {
        return $this->stops;
    }

    public function addStop(TripStop $stop): static
    {
        if (!$this->stops->contains($stop)) {
            $this->stops->add($stop);
            $stop->setTrip($this);
        }

        return $this;
    }

    public function removeStop(TripStop $stop): static
    {
        if ($this->stops->removeElement($stop)) {
            if ($stop->getTrip() === $this) {
                $stop->setTrip(null);
            }
        }

        return $this;
    }

    /** @return list<TripStop> */
    public function getOrderedStops(): array
    {
        $stops = $this->stops->toArray();
        usort($stops, static fn (TripStop $a, TripStop $b): int => $a->getStopOrder() <=> $b->getStopOrder());

        return $stops;
    }

    public function getOriginStop(): ?TripStop
    {
        $stops = $this->getOrderedStops();

        return $stops[0] ?? null;
    }

    public function getDestinationStop(): ?TripStop
    {
        $stops = $this->getOrderedStops();

        return $stops !== [] ? $stops[array_key_last($stops)] : null;
    }

    /** @return Collection<int, Reservation> */
    public function getReservations(): Collection
    {
        return $this->reservations;
    }

    /**
     * Calcule le nombre de places occupées sur chaque tronçon [stopOrder => seatsOccupied].
     * Un tronçon k correspond au segment reliant l'arrêt k à l'arrêt k+1.
     *
     * @return array<int, int>
     */
    public function getOccupiedSeatsPerSegment(): array
    {
        $stops = $this->getOrderedStops();
        $segmentCount = max(0, count($stops) - 1);
        $occupied = [];
        for ($i = 0; $i < $segmentCount; ++$i) {
            $occupied[$i] = 0;
        }

        foreach ($this->reservations as $reservation) {
            if (!$reservation->isOccupyingSeats()) {
                continue;
            }
            $start = $reservation->getBoardingStop()?->getStopOrder() ?? 0;
            $end = $reservation->getAlightingStop()?->getStopOrder() ?? 0;
            for ($seg = $start; $seg < $end; ++$seg) {
                if (isset($occupied[$seg])) {
                    $occupied[$seg] += $reservation->getSeatsBooked();
                }
            }
        }

        return $occupied;
    }

    /**
     * Retourne le minimum des places disponibles sur tous les tronçons entre $boarding et $alighting.
     */
    public function getAvailableSeatsBetween(TripStop $boarding, TripStop $alighting): int
    {
        if ($boarding->getTrip() !== $this || $alighting->getTrip() !== $this) {
            return 0;
        }
        $start = $boarding->getStopOrder();
        $end = $alighting->getStopOrder();
        if ($start >= $end) {
            return 0;
        }

        $occupied = $this->getOccupiedSeatsPerSegment();
        $minAvailable = $this->totalSeats;
        for ($seg = $start; $seg < $end; ++$seg) {
            $availableOnSeg = max(0, $this->totalSeats - ($occupied[$seg] ?? 0));
            $minAvailable = min($minAvailable, $availableOnSeg);
        }

        return $minAvailable;
    }

    public function getFullPrice(): float
    {
        $dest = $this->getDestinationStop();
        $orig = $this->getOriginStop();
        if ($dest === null || $orig === null) {
            return 0.0;
        }

        return max(0.0, round($dest->getPriceFromStart() - $orig->getPriceFromStart(), 2));
    }

    public function hasActiveReservations(): bool
    {
        foreach ($this->reservations as $reservation) {
            if ($reservation->isOccupyingSeats()) {
                return true;
            }
        }

        return false;
    }

    public function getFormattedDuration(): string
    {
        $hours = intdiv($this->estimatedDurationMinutes, 60);
        $mins = $this->estimatedDurationMinutes % 60;
        if ($hours === 0) {
            return sprintf('%d min', $mins);
        }

        return sprintf('%dh %02d', $hours, $mins);
    }
}
