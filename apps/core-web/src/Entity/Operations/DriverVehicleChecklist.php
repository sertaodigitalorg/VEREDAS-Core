<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Entity\Operations;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'operations_driver_vehicle_checklist')]
class DriverVehicleChecklist
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Driver::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Driver $driver = null;

    #[ORM\ManyToOne(targetEntity: Vehicle::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Vehicle $vehicle = null;

    #[ORM\OneToOne(targetEntity: OperationalDriverSession::class)]
    #[ORM\JoinColumn(name: 'operational_session_id', nullable: true, unique: true, onDelete: 'SET NULL')]
    private ?OperationalDriverSession $operationalSession = null;

    #[ORM\Column(type: Types::STRING, length: 32, unique: true)]
    private string $storageKey = '';

    #[ORM\Column(type: Types::INTEGER)]
    private int $departureOdometerKm = 0;

    #[ORM\Column(type: Types::JSON)]
    private array $departurePhotos = [];

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $departurePhotoMetadata = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $departureAt;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $returnOdometerKm = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $returnPhotos = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $returnPhotoMetadata = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $returnedAt = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $latestLocation = null;

    public function getLatestLocation(): ?array
    {
        return $this->latestLocation;
    }

    public function __construct()
    {
        $this->departureAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDriver(): ?Driver
    {
        return $this->driver;
    }

    public function setDriver(Driver $driver): void
    {
        $this->driver = $driver;
    }

    public function getVehicle(): ?Vehicle
    {
        return $this->vehicle;
    }

    public function setVehicle(Vehicle $vehicle): void
    {
        $this->vehicle = $vehicle;
    }

    public function getOperationalSession(): ?OperationalDriverSession
    {
        return $this->operationalSession;
    }

    public function setOperationalSession(?OperationalDriverSession $operationalSession): void
    {
        $this->operationalSession = $operationalSession;
    }

    public function getStorageKey(): string
    {
        return $this->storageKey;
    }

    public function setStorageKey(string $storageKey): void
    {
        $this->storageKey = $storageKey;
    }

    public function getDepartureOdometerKm(): int
    {
        return $this->departureOdometerKm;
    }

    public function setDepartureOdometerKm(int $departureOdometerKm): void
    {
        $this->departureOdometerKm = $departureOdometerKm;
    }

    /**
     * @return array<string, string>
     */
    public function getDeparturePhotos(): array
    {
        return $this->departurePhotos;
    }

    /**
     * @param array<string, string> $departurePhotos
     */
    public function setDeparturePhotos(array $departurePhotos): void
    {
        $this->departurePhotos = $departurePhotos;
    }

    public function getDepartureAt(): \DateTimeImmutable
    {
        return $this->departureAt;
    }

    public function getDeparturePhotoMetadata(): ?array
    {
        return $this->departurePhotoMetadata;
    }

    public function setDeparturePhotoMetadata(?array $metadata): void
    {
        $this->departurePhotoMetadata = $metadata;
    }

    public function getReturnOdometerKm(): ?int
    {
        return $this->returnOdometerKm;
    }

    public function setReturnOdometerKm(?int $returnOdometerKm): void
    {
        $this->returnOdometerKm = $returnOdometerKm;
    }

    /**
     * @return array<string, string>|null
     */
    public function getReturnPhotos(): ?array
    {
        return $this->returnPhotos;
    }

    /**
     * @param array<string, string>|null $returnPhotos
     */
    public function setReturnPhotos(?array $returnPhotos): void
    {
        $this->returnPhotos = $returnPhotos;
    }

    public function getReturnedAt(): ?\DateTimeImmutable
    {
        return $this->returnedAt;
    }

    public function getReturnPhotoMetadata(): ?array
    {
        return $this->returnPhotoMetadata;
    }

    public function setReturnPhotoMetadata(?array $metadata): void
    {
        $this->returnPhotoMetadata = $metadata;
    }

    public function setReturnedAt(?\DateTimeImmutable $returnedAt): void
    {
        $this->returnedAt = $returnedAt;
    }
}
