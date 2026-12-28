<?php

namespace App\Entity\Health;

use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'health_sanitary_transport_access_audit')]
#[ORM\Index(name: 'idx_hst_audit_transport', columns: ['sanitary_transport_id'])]
#[ORM\Index(name: 'idx_hst_audit_grant', columns: ['grant_id'])]
#[ORM\Index(name: 'idx_hst_audit_actor', columns: ['actor_id'])]
class SanitaryTransportAccessAudit
{
    final public const ACTION_GRANTED = 'granted';
    final public const ACTION_REVOKED = 'revoked';
    final public const ACTION_CONSULTED = 'consulted';
    final public const ACTION_DENIED = 'denied';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SanitaryTransport::class)]
    #[ORM\JoinColumn(name: 'sanitary_transport_id', nullable: false, onDelete: 'CASCADE')]
    private SanitaryTransport $transport;

    #[ORM\ManyToOne(targetEntity: SanitaryTransportAccessGrant::class)]
    #[ORM\JoinColumn(name: 'grant_id', nullable: true, onDelete: 'SET NULL')]
    private ?SanitaryTransportAccessGrant $grant;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'actor_id', nullable: false)]
    private User $actor;

    #[ORM\Column(type: Types::STRING, length: 24)]
    private string $action;

    #[ORM\Column(type: Types::STRING, length: 160)]
    private string $purpose;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $reason = null;

    #[ORM\Column(name: 'occurred_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $occurredAt;

    public function __construct(
        SanitaryTransport $transport,
        ?SanitaryTransportAccessGrant $grant,
        User $actor,
        string $action,
        string $purpose,
        ?string $reason = null,
        ?\DateTimeImmutable $occurredAt = null,
    ) {
        $this->transport = $transport;
        $this->grant = $grant;
        $this->actor = $actor;
        $this->action = mb_strtolower(trim($action));
        $this->purpose = mb_substr(trim($purpose), 0, 160);
        $this->reason = null !== $reason && '' !== trim($reason) ? mb_substr(trim($reason), 0, 255) : null;
        $this->occurredAt = $occurredAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTransport(): SanitaryTransport
    {
        return $this->transport;
    }

    public function getGrant(): ?SanitaryTransportAccessGrant
    {
        return $this->grant;
    }

    public function getActor(): User
    {
        return $this->actor;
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
