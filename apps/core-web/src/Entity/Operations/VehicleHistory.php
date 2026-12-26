<?php

declare(strict_types=1);

namespace App\Entity\Operations;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'operations_vehicle_history')]
class VehicleHistory
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Vehicle::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Vehicle $vehicle;

    #[ORM\Column(name: 'operational_status', type: Types::STRING, length: 40)]
    private string $operationalStatus;

    #[ORM\Column(name: 'assigned_department', type: Types::STRING, length: 120, nullable: true)]
    private ?string $assignedDepartment;

    #[ORM\Column(name: 'garage_location', type: Types::STRING, length: 160, nullable: true)]
    private ?string $garageLocation;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $reason;

    #[ORM\Column(name: 'recorded_by', type: Types::STRING, length: 80, nullable: true)]
    private ?string $recordedBy;

    #[ORM\Column(name: 'recorded_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $recordedAt;

    public function __construct(
        Vehicle $vehicle,
        ?string $reason = null,
        ?string $recordedBy = null,
        ?\DateTimeImmutable $recordedAt = null,
    ) {
        $this->vehicle = $vehicle;
        $this->operationalStatus = $vehicle->getOperationalStatus();
        $this->assignedDepartment = $vehicle->getAssignedDepartment();
        $this->garageLocation = $vehicle->getGarageLocation();
        $this->reason = null !== $reason && '' !== trim($reason) ? trim($reason) : null;
        $this->recordedBy = null !== $recordedBy && '' !== trim($recordedBy) ? trim($recordedBy) : null;
        $this->recordedAt = $recordedAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVehicle(): Vehicle
    {
        return $this->vehicle;
    }

    public function getOperationalStatus(): string
    {
        return $this->operationalStatus;
    }

    public function getAssignedDepartment(): ?string
    {
        return $this->assignedDepartment;
    }

    public function getGarageLocation(): ?string
    {
        return $this->garageLocation;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getRecordedBy(): ?string
    {
        return $this->recordedBy;
    }

    public function getRecordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }
}
