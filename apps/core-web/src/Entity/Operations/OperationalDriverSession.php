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
use App\Repository\OperationalDriverSessionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: OperationalDriverSessionRepository::class)]
#[ORM\Table(name: 'operations_driver_operational_session')]
#[ORM\Index(name: 'idx_operational_driver_session_org', columns: ['organization_id', 'status'])]
#[ORM\Index(name: 'idx_operational_driver_session_history', columns: ['driver_id', 'started_at'])]
#[ORM\Index(name: 'idx_operational_driver_session_vehicle_history', columns: ['vehicle_id', 'started_at'])]
#[ORM\UniqueConstraint(name: 'uniq_operational_session_occurrence', columns: ['occurrence'])]
#[ORM\UniqueConstraint(name: 'uniq_operational_session_active_driver', columns: ['driver_id'], options: ['where' => '(((status)::text = \'active\'::text) AND (ended_at IS NULL))'])]
#[ORM\UniqueConstraint(name: 'uniq_operational_session_active_vehicle', columns: ['vehicle_id'], options: ['where' => '(((status)::text = \'active\'::text) AND (ended_at IS NULL))'])]
class OperationalDriverSession
{
    final public const STATUS_ACTIVE = 'active';
    final public const STATUS_CLOSED = 'closed';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Driver::class)]
    #[ORM\JoinColumn(name: 'driver_id', nullable: false)]
    private Driver $driver;

    #[ORM\ManyToOne(targetEntity: Vehicle::class)]
    #[ORM\JoinColumn(name: 'vehicle_id', nullable: false)]
    private Vehicle $vehicle;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'organization_id', nullable: false)]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: DriverAllocation::class)]
    #[ORM\JoinColumn(name: 'allocation_id', nullable: true)]
    private ?DriverAllocation $allocation;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $endedAt = null;

    #[ORM\Column(type: Types::STRING, length: 20)]
    private string $status = self::STATUS_ACTIVE;

    #[ORM\ManyToOne(targetEntity: Driver::class)]
    #[ORM\JoinColumn(name: 'opened_by_driver_id', nullable: true)]
    private ?Driver $openedByDriver;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'opened_by_id', nullable: true)]
    private ?User $openedBy;

    #[ORM\Column(type: Types::INTEGER)]
    private int $revision = 1;

    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $occurrence;

    public function __construct(
        Driver $driver,
        Vehicle $vehicle,
        Organization $organization,
        ?DriverAllocation $allocation,
        ?Driver $openedByDriver = null,
        ?User $openedBy = null,
        ?\DateTimeImmutable $startedAt = null,
    ) {
        if (null === $openedByDriver && null === $openedBy) {
            throw new \DomainException('A sessão operacional deve registrar quem a abriu.');
        }
        $this->driver = $driver;
        $this->vehicle = $vehicle;
        $this->organization = $organization;
        $this->allocation = $allocation;
        $this->openedByDriver = $openedByDriver;
        $this->openedBy = $openedBy;
        $this->startedAt = $startedAt ?? new \DateTimeImmutable();
        $this->occurrence = bin2hex(random_bytes(32));
    }

    public function close(?\DateTimeImmutable $at = null): void
    {
        if (self::STATUS_ACTIVE !== $this->status) {
            throw new \DomainException('Sessão operacional já encerrada.');
        }
        $endedAt = $at ?? new \DateTimeImmutable();
        if ($endedAt < $this->startedAt) {
            throw new \DomainException('Encerramento anterior ao início.');
        }
        $this->endedAt = $endedAt;
        $this->status = self::STATUS_CLOSED;
        ++$this->revision;
    }

    public function isActive(): bool
    {
        return self::STATUS_ACTIVE === $this->status && null === $this->endedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDriver(): Driver
    {
        return $this->driver;
    }

    public function getVehicle(): Vehicle
    {
        return $this->vehicle;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getAllocation(): ?DriverAllocation
    {
        return $this->allocation;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getEndedAt(): ?\DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getRevision(): int
    {
        return $this->revision;
    }

    public function getOccurrence(): string
    {
        return $this->occurrence;
    }

    public function getOpenedBy(): ?User
    {
        return $this->openedBy;
    }

    public function getOpenedByDriver(): ?Driver
    {
        return $this->openedByDriver;
    }
}
