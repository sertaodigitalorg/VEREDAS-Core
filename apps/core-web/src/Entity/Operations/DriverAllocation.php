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

use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Repository\DriverAllocationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DriverAllocationRepository::class)]
#[ORM\Table(name: 'operations_driver_allocation')]
#[ORM\Index(name: 'idx_driver_allocation_driver_period', columns: ['driver_id', 'starts_at', 'ends_at'])]
#[ORM\Index(name: 'idx_driver_allocation_vehicle_period', columns: ['vehicle_id', 'starts_at', 'ends_at'])]
#[ORM\Index(name: 'idx_driver_allocation_destination_status', columns: ['destination_organization_id', 'status'])]
class DriverAllocation
{
    final public const STATUS_PENDING = 'pending';
    final public const STATUS_APPROVED = 'approved';
    final public const STATUS_REJECTED = 'rejected';
    final public const STATUS_REVOKED = 'revoked';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'source_organization_id', nullable: false)]
    private Organization $sourceOrganization;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'destination_organization_id', nullable: false)]
    private Organization $destinationOrganization;

    #[ORM\ManyToOne(targetEntity: Driver::class)]
    #[ORM\JoinColumn(name: 'driver_id', nullable: false)]
    private Driver $driver;

    #[ORM\ManyToOne(targetEntity: Vehicle::class)]
    #[ORM\JoinColumn(name: 'vehicle_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Vehicle $vehicle;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $endsAt;

    #[ORM\Column(type: Types::STRING, length: 500)]
    private string $reason;

    #[ORM\Column(type: Types::STRING, length: 20)]
    private string $status = self::STATUS_PENDING;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'requested_by_id', nullable: false)]
    private User $requestedBy;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'approver_id', nullable: true)]
    private ?User $approver = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $approvedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'reviewed_by_id', nullable: true)]
    private ?User $reviewedBy = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'revoked_by_id', nullable: true)]
    private ?User $revokedBy = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        Organization $sourceOrganization,
        Organization $destinationOrganization,
        Driver $driver,
        ?Vehicle $vehicle,
        \DateTimeImmutable $startsAt,
        \DateTimeImmutable $endsAt,
        string $reason,
        User $requestedBy,
    ) {
        $reason = trim($reason);
        if ($endsAt <= $startsAt) {
            throw new \DomainException('A alocação deve encerrar depois do início.');
        }
        if ('' === $reason || 500 < mb_strlen($reason)) {
            throw new \DomainException('Motivo da alocação inválido.');
        }
        $this->sourceOrganization = $sourceOrganization;
        $this->destinationOrganization = $destinationOrganization;
        $this->driver = $driver;
        $this->vehicle = $vehicle;
        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;
        $this->reason = $reason;
        $this->requestedBy = $requestedBy;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function approve(User $approver, ?\DateTimeImmutable $at = null): void
    {
        $this->requirePending();
        $this->status = self::STATUS_APPROVED;
        $this->approver = $approver;
        $this->approvedAt = $at ?? new \DateTimeImmutable();
        $this->reviewedBy = $approver;
        $this->reviewedAt = $this->approvedAt;
        $this->touch();
    }

    public function reject(User $reviewer, ?\DateTimeImmutable $at = null): void
    {
        $this->requirePending();
        $this->status = self::STATUS_REJECTED;
        $this->reviewedBy = $reviewer;
        $this->reviewedAt = $at ?? new \DateTimeImmutable();
        $this->touch();
    }

    public function revoke(User $reviewer, ?\DateTimeImmutable $at = null): void
    {
        if (self::STATUS_APPROVED !== $this->status) {
            throw new \DomainException('Somente alocações aprovadas podem ser revogadas.');
        }
        $this->status = self::STATUS_REVOKED;
        $this->revokedBy = $reviewer;
        $this->revokedAt = $at ?? new \DateTimeImmutable();
        $this->touch();
    }

    public function allowsNewAssignmentAt(\DateTimeImmutable $at): bool
    {
        return self::STATUS_APPROVED === $this->status
            && $this->startsAt <= $at
            && $at < $this->endsAt
            && (null === $this->revokedAt || $this->revokedAt > $at);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSourceOrganization(): Organization
    {
        return $this->sourceOrganization;
    }

    public function getDestinationOrganization(): Organization
    {
        return $this->destinationOrganization;
    }

    public function getDriver(): Driver
    {
        return $this->driver;
    }

    public function getVehicle(): ?Vehicle
    {
        return $this->vehicle;
    }

    public function getStartsAt(): \DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): \DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getRequestedBy(): User
    {
        return $this->requestedBy;
    }

    public function getApprover(): ?User
    {
        return $this->approver;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function requirePending(): void
    {
        if (self::STATUS_PENDING !== $this->status) {
            throw new \DomainException('A alocação não está pendente.');
        }
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
