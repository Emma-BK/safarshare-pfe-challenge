<?php

namespace App\Entity;

use App\Repository\ReservationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\Table(name: 'reservations')]
#[ORM\Index(name: 'IDX_RESERVATIONS_STATUS', columns: ['status'])]
class Reservation
{
    public const STATUS_CONFIRMED = 'CONFIRMED';
    public const STATUS_CANCELLED_BY_PASSENGER = 'CANCELLED_BY_PASSENGER';
    public const STATUS_CANCELLED_BY_DRIVER = 'CANCELLED_BY_DRIVER';
    public const STATUS_COMPLETED = 'COMPLETED';

    public const PAYMENT_SIMULATED_PAID = 'SIMULATED_PAID';
    public const PAYMENT_REFUNDED = 'REFUNDED';
    public const PAYMENT_PARTIAL_REFUND = 'PARTIAL_REFUND';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Trip $trip = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $passenger = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?TripStop $boardingStop = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?TripStop $alightingStop = null;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 8)]
    private int $seatsBooked = 1;

    #[ORM\Column]
    private float $unitPrice = 0.0;

    #[ORM\Column]
    private float $totalPrice = 0.0;

    #[ORM\Column(length: 30)]
    private string $status = self::STATUS_CONFIRMED;

    #[ORM\Column(length: 30)]
    private string $paymentStatus = self::PAYMENT_SIMULATED_PAID;

    #[ORM\Column(length: 64)]
    private string $paymentReference = '';

    #[ORM\Column]
    private float $refundAmount = 0.0;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $cancellationReason = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Review> */
    #[ORM\OneToMany(targetEntity: Review::class, mappedBy: 'reservation')]
    private Collection $reviews;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->paymentReference = 'PAY-' . strtoupper(bin2hex(random_bytes(5)));
        $this->reviews = new ArrayCollection();
    }

    public function __toString(): string
    {
        return sprintf('#%d (%s → %s)', $this->id ?? 0, $this->boardingStop?->getCity()?->getName() ?? '?', $this->alightingStop?->getCity()?->getName() ?? '?');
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

    public function getPassenger(): ?User
    {
        return $this->passenger;
    }

    public function setPassenger(?User $passenger): static
    {
        $this->passenger = $passenger;

        return $this;
    }

    public function getBoardingStop(): ?TripStop
    {
        return $this->boardingStop;
    }

    public function setBoardingStop(?TripStop $boardingStop): static
    {
        $this->boardingStop = $boardingStop;

        return $this;
    }

    public function getAlightingStop(): ?TripStop
    {
        return $this->alightingStop;
    }

    public function setAlightingStop(?TripStop $alightingStop): static
    {
        $this->alightingStop = $alightingStop;

        return $this;
    }

    public function getSeatsBooked(): int
    {
        return $this->seatsBooked;
    }

    public function setSeatsBooked(int $seatsBooked): static
    {
        $this->seatsBooked = $seatsBooked;

        return $this;
    }

    public function getUnitPrice(): float
    {
        return $this->unitPrice;
    }

    public function setUnitPrice(float $unitPrice): static
    {
        $this->unitPrice = round($unitPrice, 2);

        return $this;
    }

    public function getTotalPrice(): float
    {
        return $this->totalPrice;
    }

    public function setTotalPrice(float $totalPrice): static
    {
        $this->totalPrice = round($totalPrice, 2);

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

    public function getPaymentStatus(): string
    {
        return $this->paymentStatus;
    }

    public function setPaymentStatus(string $paymentStatus): static
    {
        $this->paymentStatus = $paymentStatus;

        return $this;
    }

    public function getPaymentReference(): string
    {
        return $this->paymentReference;
    }

    public function setPaymentReference(string $paymentReference): static
    {
        $this->paymentReference = $paymentReference;

        return $this;
    }

    public function getRefundAmount(): float
    {
        return $this->refundAmount;
    }

    public function setRefundAmount(float $refundAmount): static
    {
        $this->refundAmount = round($refundAmount, 2);

        return $this;
    }

    public function getCancellationReason(): ?string
    {
        return $this->cancellationReason;
    }

    public function setCancellationReason(?string $cancellationReason): static
    {
        $this->cancellationReason = $cancellationReason;

        return $this;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function setCancelledAt(?\DateTimeImmutable $cancelledAt): static
    {
        $this->cancelledAt = $cancelledAt;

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

    public function isOccupyingSeats(): bool
    {
        return in_array($this->status, [self::STATUS_CONFIRMED, self::STATUS_COMPLETED], true);
    }

    public function isCancelled(): bool
    {
        return in_array($this->status, [self::STATUS_CANCELLED_BY_PASSENGER, self::STATUS_CANCELLED_BY_DRIVER], true);
    }

    public function getSegmentDistanceKm(): float
    {
        if ($this->boardingStop === null || $this->alightingStop === null) {
            return 0.0;
        }

        return max(0.0, round($this->alightingStop->getDistanceFromStartKm() - $this->boardingStop->getDistanceFromStartKm(), 2));
    }

    /** @return Collection<int, Review> */
    public function getReviews(): Collection
    {
        return $this->reviews;
    }

    public function hasReviewBy(User $author): bool
    {
        foreach ($this->reviews as $review) {
            if ($review->getAuthor()?->getId() === $author->getId()) {
                return true;
            }
        }

        return false;
    }
}
