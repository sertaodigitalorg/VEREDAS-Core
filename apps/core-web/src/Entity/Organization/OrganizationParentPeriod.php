<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Entity\Organization;

use App\Entity\User;
use App\Repository\OrganizationParentPeriodRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: OrganizationParentPeriodRepository::class)]
#[ORM\Table(name: 'organization_parent_period')]
#[ORM\Index(name: 'idx_organization_parent_period_org', columns: ['organization_id'])]
#[ORM\UniqueConstraint(name: 'uniq_organization_open_parent_period', columns: ['organization_id'], options: ['where' => '(valid_until IS NULL)'])]
class OrganizationParentPeriod
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'organization_id', nullable: false)]
    private Organization $organization;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'parent_id', nullable: true)]
    private ?Organization $parent;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'changed_by_id', nullable: false)]
    private User $changedBy;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $validFrom;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    public function __construct(
        Organization $organization,
        ?Organization $parent,
        User $changedBy,
        \DateTimeImmutable $validFrom,
    ) {
        $this->organization = $organization;
        $this->parent = $parent;
        $this->changedBy = $changedBy;
        $this->validFrom = $validFrom;
    }

    public function close(\DateTimeImmutable $validUntil): void
    {
        if (null !== $this->validUntil || $validUntil < $this->validFrom) {
            throw new \DomainException('Período histórico inválido.');
        }
        $this->validUntil = $validUntil;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getParent(): ?Organization
    {
        return $this->parent;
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
