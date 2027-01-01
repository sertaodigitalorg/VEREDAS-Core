<?php

namespace App\Entity\Citizen;

use App\Entity\Organization\Organization;
use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'citizen_person_link_audit')]
#[ORM\Index(name: 'idx_citizen_link_audit_link_id', columns: ['link_id'])]
#[ORM\Index(name: 'idx_citizen_link_audit_link', columns: ['link_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_citizen_link_audit_actor', columns: ['actor_id'])]
#[ORM\Index(name: 'idx_citizen_link_audit_org', columns: ['organization_id'])]
class CitizenPersonLinkAudit
{
    final public const ACTION_REQUESTED = 'requested';
    final public const ACTION_APPROVED = 'approved';
    final public const ACTION_REJECTED = 'rejected';
    final public const ACTION_REVOKED = 'revoked';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CitizenPersonLink::class)]
    #[ORM\JoinColumn(name: 'link_id', nullable: false, onDelete: 'CASCADE')]
    private CitizenPersonLink $link;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'actor_id', nullable: false)]
    private User $actor;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'organization_id', nullable: false)]
    private Organization $organization;

    #[ORM\Column(type: Types::STRING, length: 20)]
    private string $module;

    #[ORM\Column(type: Types::STRING, length: 24)]
    private string $action;

    #[ORM\Column(type: Types::STRING, length: 160)]
    private string $purpose;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $reason = null;

    #[ORM\Column(name: 'occurred_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $occurredAt;

    public function __construct(
        CitizenPersonLink $link,
        User $actor,
        string $action,
        string $purpose,
        ?string $reason = null,
        ?\DateTimeImmutable $occurredAt = null,
    ) {
        $this->link = $link;
        $this->actor = $actor;
        $this->organization = $link->getOrganization();
        $this->module = $link->getModule();
        $this->action = mb_strtolower(trim($action));
        $this->purpose = mb_substr(trim($purpose), 0, 160);
        $this->reason = null !== $reason && '' !== trim($reason) ? mb_substr(trim($reason), 0, 255) : null;
        $this->occurredAt = $occurredAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLink(): CitizenPersonLink
    {
        return $this->link;
    }

    public function getActor(): User
    {
        return $this->actor;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getModule(): string
    {
        return $this->module;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getPurpose(): string
    {
        return $this->purpose;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
