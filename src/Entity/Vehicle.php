<?php

namespace App\Entity;

use App\Repository\VehicleRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: VehicleRepository::class)]
#[ORM\Table(name: 'vehicles')]
#[ORM\UniqueConstraint(name: 'UNIQ_VEHICLES_PLATE', fields: ['plateNumber'])]
class Vehicle
{
    public const FUEL_TYPES = ['diesel', 'essence', 'hybride', 'electrique'];
    public const COMFORT_LEVELS = ['standard', 'confort', 'premium'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'vehicles')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $owner = null;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    private string $brand = '';

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    private string $model = '';

    #[ORM\Column]
    #[Assert\Range(min: 1995, max: 2030)]
    private int $year = 2022;

    #[ORM\Column(length: 40)]
    #[Assert\NotBlank]
    private string $color = '';

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank]
    private string $plateNumber = '';

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 8)]
    private int $seatsCapacity = 4;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: self::FUEL_TYPES)]
    private string $fuelType = 'diesel';

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: self::COMFORT_LEVELS)]
    private string $comfortLevel = 'confort';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return sprintf('%s %s (%s)', $this->brand, $this->model, $this->plateNumber);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): static
    {
        $this->owner = $owner;

        return $this;
    }

    public function getBrand(): string
    {
        return $this->brand;
    }

    public function setBrand(string $brand): static
    {
        $this->brand = trim($brand);

        return $this;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function setModel(string $model): static
    {
        $this->model = trim($model);

        return $this;
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function setYear(int $year): static
    {
        $this->year = $year;

        return $this;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function setColor(string $color): static
    {
        $this->color = trim($color);

        return $this;
    }

    public function getPlateNumber(): string
    {
        return $this->plateNumber;
    }

    public function setPlateNumber(string $plateNumber): static
    {
        $this->plateNumber = mb_strtoupper(trim($plateNumber));

        return $this;
    }

    public function getSeatsCapacity(): int
    {
        return $this->seatsCapacity;
    }

    public function setSeatsCapacity(int $seatsCapacity): static
    {
        $this->seatsCapacity = $seatsCapacity;

        return $this;
    }

    public function getFuelType(): string
    {
        return $this->fuelType;
    }

    public function setFuelType(string $fuelType): static
    {
        $this->fuelType = $fuelType;

        return $this;
    }

    public function getComfortLevel(): string
    {
        return $this->comfortLevel;
    }

    public function setComfortLevel(string $comfortLevel): static
    {
        $this->comfortLevel = $comfortLevel;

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
}
