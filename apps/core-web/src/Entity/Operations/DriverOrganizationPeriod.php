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
use App\Repository\DriverOrganizationPeriodRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DriverOrganizationPeriodRepository::class)]
#[ORM\Table(name: 'operations_driver_organization_period')]
#[ORM\Index(name: 'idx_driver_org_period_driver', columns: ['driver_id'])]
#[ORM\UniqueConstraint(name: 'uniq_driver_open_org_period', columns: ['driver_id'], options: ['where' => '(valid_until IS NULL)'])]
class DriverOrganizationPeriod
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Driver::class)]
    #[ORM\JoinColumn(name: 'driver_id', nullable: false)]
    private Driver $driver;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'organization_id', nullable: false)]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'changed_by_id', nullable: false)]
    private User $changedBy;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $validFrom;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    public function __construct(
        Driver $driver,
        Organization $organization,
        User $changedBy,
        ?\DateTimeImmutable $validFrom = null,
    ) {
        $this->driver = $driver;
        $this->organization = $organization;
        $this->changedBy = $changedBy;
        $this->validFrom = $validFrom ?? new \DateTimeImmutable();
    }

    public function close(\DateTimeImmutable $validUntil): void
    {
        if (null !== $this->validUntil || $validUntil < $this->validFrom) {
            throw new \DomainException('Período de alocação inválido.');
        }
        $this->validUntil = $validUntil;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getChangedBy(): User
    {
        return $this->changedBy;
    }

    public function getValidFrom(): \DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->validUntil;
    }
}
