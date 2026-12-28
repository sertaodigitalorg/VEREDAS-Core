<?php

namespace App\Entity\Health;

use App\Entity\Organization\Organization;
use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Explicit, time-bounded, revocable portal viewing grant for a single sanitary transport trip.
 */
#[ORM\Entity]
#[ORM\Table(name: 'health_sanitary_transport_access_grant')]
#[ORM\Index(name: 'idx_hst_grant_transport', columns: ['sanitary_transport_id'])]
#[ORM\Index(name: 'idx_hst_grant_user', columns: ['user_id'])]
#[ORM\Index(name: 'idx_hst_grant_org', columns: ['organization_id'])]
#[ORM\Index(name: 'idx_hst_grant_granted_by', columns: ['granted_by_id'])]
#[ORM\Index(name: 'idx_hst_grant_revoked_by', columns: ['revoked_by_id'])]
class SanitaryTransportAccessGrant
{
    final public const ROLE_PATIENT = 'patient';
    final public const ROLE_GUARDIAN = 'guardian';
    final public const ROLE_AUTHORIZED_THIRD_PARTY = 'authorized_third_party';

    /** @var list<string> Strictly operational fields; clinical/medical/other-passenger fields are never allowed. */
    final public const OPERATIONAL_ALLOWED_FIELDS = [
        'transportDate',
        'origin',
        'destination',
        'vehicle',
        'priority',
        'status',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SanitaryTransport::class)]
    #[ORM\JoinColumn(name: 'sanitary_transport_id', nullable: false, onDelete: 'CASCADE')]
    private SanitaryTransport $transport;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false)]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'organization_id', nullable: false)]
    private Organization $organization;

    #[ORM\Column(name: 'access_role', type: Types::STRING, length: 30)]
    private string $accessRole;

    #[ORM\Column(type: Types::STRING, length: 160)]
    private string $purpose;

    /** @var list<string> */
    #[ORM\Column(name: 'allowed_fields', type: Types::JSON)]
    private array $allowedFields;

    #[ORM\Column(name: 'valid_from', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $validFrom;

    #[ORM\Column(name: 'valid_until', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validUntil;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'granted_by_id', nullable: false)]
    private User $grantedBy;

    #[ORM\Column(name: 'revoked_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'revoked_by_id', nullable: true)]
    private ?User $revokedBy = null;

    #[ORM\Column(name: 'revocation_reason', type: Types::STRING, length: 255, nullable: true)]
    private ?string $revocationReason = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /**
     * @param list<string> $allowedFields
     */
    public function __construct(
        SanitaryTransport $transport,
        User $user,
        Organization $organization,
        string $accessRole,
        string $purpose,
        array $allowedFields,
        User $grantedBy,
        ?\DateTimeImmutable $validFrom = null,
        ?\DateTimeImmutable $validUntil = null,
        ?\DateTimeImmutable $createdAt = null,
    ) {
        $accessRole = mb_strtolower(trim($accessRole));
        if (!in_array($accessRole, [self::ROLE_PATIENT, self::ROLE_GUARDIAN, self::ROLE_AUTHORIZED_THIRD_PARTY], true)) {
            throw new \DomainException('Papel de acesso a viagem invalido.');
        }

        $purpose = trim($purpose);
        if ('' === $purpose || mb_strlen($purpose) > 160) {
            throw new \DomainException('Finalidade da concessao obrigatoria (ate 160 caracteres).');
        }

        $filteredFields = array_values(array_unique(array_filter(
            $allowedFields,
            static fn (mixed $f): bool => is_string($f) && in_array($f, self::OPERATIONAL_ALLOWED_FIELDS, true),
        )));
        if ([] === $filteredFields) {
            $filteredFields = self::OPERATIONAL_ALLOWED_FIELDS;
        }

        $now = $createdAt ?? new \DateTimeImmutable();
        $validFrom ??= $now;
        if (null !== $validUntil && $validUntil <= $validFrom) {
            throw new \DomainException('O prazo de validade deve encerrar depois do inicio.');
        }

        $this->transport = $transport;
        $this->user = $user;
        $this->organization = $organization;
        $this->accessRole = $accessRole;
        $this->purpose = $purpose;
        $this->allowedFields = $filteredFields;
        $this->grantedBy = $grantedBy;
        $this->validFrom = $validFrom;
        $this->validUntil = $validUntil;
        $this->createdAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTransport(): SanitaryTransport
    {
        return $this->transport;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getAccessRole(): string
    {
        return $this->accessRole;
    }

    public function getPurpose(): string
    {
        return $this->purpose;
    }

    /** @return list<string> */
    public function getAllowedFields(): array
    {
        return $this->allowedFields;
    }

    public function getValidFrom(): \DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->validUntil;
    }

    public function getGrantedBy(): User
    {
        return $this->grantedBy;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function revoke(User $actor, string $reason, ?\DateTimeImmutable $at = null): void
    {
        $reason = trim($reason);
        if ('' === $reason) {
            throw new \DomainException('Informe o motivo da revogacao da concessao.');
        }
        $at ??= new \DateTimeImmutable();
        if (null !== $this->revokedAt && $this->revokedAt <= $at) {
            throw new \DomainException('Concessao de viagem ja revogada.');
        }
        $this->revokedAt = $at;
        $this->revokedBy = $actor;
        $this->revocationReason = mb_substr($reason, 0, 255);
    }

    public function isActiveAt(\DateTimeImmutable $at): bool
    {
        return $this->validFrom <= $at
            && (null === $this->validUntil || $this->validUntil > $at)
            && (null === $this->revokedAt || $this->revokedAt > $at);
    }
}
