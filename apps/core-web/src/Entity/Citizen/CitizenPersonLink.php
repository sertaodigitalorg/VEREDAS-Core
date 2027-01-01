<?php

namespace App\Entity\Citizen;

use App\Entity\Organization\Organization;
use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'citizen_person_link')]
#[ORM\Index(name: 'idx_citizen_link_user', columns: ['user_id'])]
#[ORM\Index(name: 'idx_citizen_link_org', columns: ['organization_id'])]
#[ORM\Index(name: 'idx_citizen_link_user_status', columns: ['user_id', 'status'])]
#[ORM\Index(name: 'idx_citizen_link_org_module_status', columns: ['organization_id', 'module', 'status'])]
#[ORM\Index(name: 'idx_citizen_link_person', columns: ['module', 'person_type', 'person_id'])]
#[ORM\Index(name: 'idx_citizen_link_decided_by', columns: ['decided_by_id'])]
#[ORM\Index(name: 'idx_citizen_link_revoked_by', columns: ['revoked_by_id'])]
#[ORM\Index(name: 'idx_citizen_link_assisted_by', columns: ['assisted_by_id'])]
class CitizenPersonLink
{
    final public const MODULE_HEALTH = 'health';
    final public const MODULE_EDUCATION = 'education';

    final public const PERSON_PATIENT = 'patient';
    final public const PERSON_STUDENT = 'student';

    final public const RELATIONSHIP_SELF = 'self';
    final public const RELATIONSHIP_GUARDIAN = 'guardian';
    final public const RELATIONSHIP_AUTHORIZED_THIRD_PARTY = 'authorized_third_party';

    final public const STATUS_PENDING = 'pending';
    final public const STATUS_APPROVED = 'approved';
    final public const STATUS_REJECTED = 'rejected';
    final public const STATUS_REVOKED = 'revoked';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false)]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'organization_id', nullable: false)]
    private Organization $organization;

    #[ORM\Column(type: Types::STRING, length: 20)]
    private string $module;

    #[ORM\Column(name: 'person_type', type: Types::STRING, length: 20)]
    private string $personType;

    #[ORM\Column(name: 'person_id', type: Types::INTEGER)]
    private int $personId;

    #[ORM\Column(name: 'relationship_type', type: Types::STRING, length: 30)]
    private string $relationshipType;

    #[ORM\Column(type: Types::STRING, length: 160)]
    private string $purpose;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $scope;

    #[ORM\Column(name: 'can_consult', type: Types::BOOLEAN)]
    private bool $canConsult = true;

    #[ORM\Column(name: 'can_act', type: Types::BOOLEAN)]
    private bool $canAct = false;

    #[ORM\Column(type: Types::STRING, length: 20)]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column(name: 'valid_from', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validFrom = null;

    #[ORM\Column(name: 'valid_until', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    #[ORM\Column(name: 'requested_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $requestedAt;

    #[ORM\Column(name: 'decided_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'decided_by_id', nullable: true)]
    private ?User $decidedBy = null;

    #[ORM\Column(name: 'decision_reason', type: Types::STRING, length: 255, nullable: true)]
    private ?string $decisionReason = null;

    #[ORM\Column(name: 'revoked_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'revoked_by_id', nullable: true)]
    private ?User $revokedBy = null;

    #[ORM\Column(name: 'revocation_reason', type: Types::STRING, length: 255, nullable: true)]
    private ?string $revocationReason = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'assisted_by_id', nullable: true)]
    private ?User $assistedBy = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        User $user,
        Organization $organization,
        string $module,
        string $personType,
        int $personId,
        string $relationshipType,
        string $purpose,
        string $scope,
        ?User $assistedBy = null,
        ?\DateTimeImmutable $now = null,
    ) {
        $module = mb_strtolower(trim($module));
        if (!in_array($module, [self::MODULE_HEALTH, self::MODULE_EDUCATION], true)) {
            throw new \DomainException('Módulo do vínculo cidadão inválido.');
        }

        $personType = mb_strtolower(trim($personType));
        if (
            (self::MODULE_HEALTH === $module && self::PERSON_PATIENT !== $personType)
            || (self::MODULE_EDUCATION === $module && self::PERSON_STUDENT !== $personType)
        ) {
            throw new \DomainException('Tipo de pessoa incompatível com o módulo informado.');
        }

        if ($personId <= 0) {
            throw new \DomainException('Identificador da pessoa inválido.');
        }

        $relationshipType = mb_strtolower(trim($relationshipType));
        if (!in_array($relationshipType, [self::RELATIONSHIP_SELF, self::RELATIONSHIP_GUARDIAN, self::RELATIONSHIP_AUTHORIZED_THIRD_PARTY], true)) {
            throw new \DomainException('Tipo de vínculo cidadão inválido.');
        }

        $purpose = trim($purpose);
        $scope = mb_strtolower(trim($scope));
        if ('' === $purpose || mb_strlen($purpose) > 160 || '' === $scope || mb_strlen($scope) > 80) {
            throw new \DomainException('Finalidade e escopo do vínculo são obrigatórios.');
        }

        $now ??= new \DateTimeImmutable();
        $this->user = $user;
        $this->organization = $organization;
        $this->module = $module;
        $this->personType = $personType;
        $this->personId = $personId;
        $this->relationshipType = $relationshipType;
        $this->purpose = $purpose;
        $this->scope = $scope;
        $this->assistedBy = $assistedBy;
        $this->requestedAt = $now;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getModule(): string
    {
        return $this->module;
    }

    public function getPersonType(): string
    {
        return $this->personType;
    }

    public function getPersonId(): int
    {
        return $this->personId;
    }

    public function getRelationshipType(): string
    {
        return $this->relationshipType;
    }

    public function getPurpose(): string
    {
        return $this->purpose;
    }

    public function getScope(): string
    {
        return $this->scope;
    }

    public function canConsult(): bool
    {
        return $this->canConsult;
    }

    public function canAct(): bool
    {
        return $this->canAct;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getValidFrom(): ?\DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->validUntil;
    }

    public function getRequestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function getDecidedAt(): ?\DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function getDecidedBy(): ?User
    {
        return $this->decidedBy;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function getRevokedBy(): ?User
    {
        return $this->revokedBy;
    }

    public function getAssistedBy(): ?User
    {
        return $this->assistedBy;
    }

    public function approve(
        User $actor,
        bool $canConsult,
        bool $canAct,
        ?\DateTimeImmutable $validFrom = null,
        ?\DateTimeImmutable $validUntil = null,
        ?string $purpose = null,
        ?string $scope = null,
        ?string $reason = null,
        ?\DateTimeImmutable $at = null,
    ): void {
        if (self::STATUS_PENDING !== $this->status) {
            throw new \DomainException('Somente vínculos pendentes podem ser validados.');
        }
        $at ??= new \DateTimeImmutable();
        $validFrom ??= $at;
        if (null !== $validUntil && $validUntil <= $validFrom) {
            throw new \DomainException('O prazo de validade deve encerrar depois do início.');
        }

        if (null !== $purpose && '' !== trim($purpose)) {
            $this->purpose = mb_substr(trim($purpose), 0, 160);
        }
        if (null !== $scope && '' !== trim($scope)) {
            $this->scope = mb_substr(mb_strtolower(trim($scope)), 0, 80);
        }

        $this->canConsult = $canConsult;
        $this->canAct = $canAct;
        $this->validFrom = $validFrom;
        $this->validUntil = $validUntil;
        $this->status = self::STATUS_APPROVED;
        $this->decidedAt = $at;
        $this->decidedBy = $actor;
        $this->decisionReason = null !== $reason && '' !== trim($reason) ? mb_substr(trim($reason), 0, 255) : null;
        $this->updatedAt = $at;
    }

    public function reject(User $actor, string $reason, ?\DateTimeImmutable $at = null): void
    {
        if (self::STATUS_PENDING !== $this->status) {
            throw new \DomainException('Somente vínculos pendentes podem ser recusados.');
        }
        $reason = trim($reason);
        if ('' === $reason) {
            throw new \DomainException('Informe o motivo da recusa do vínculo.');
        }

        $at ??= new \DateTimeImmutable();
        $this->status = self::STATUS_REJECTED;
        $this->decidedAt = $at;
        $this->decidedBy = $actor;
        $this->decisionReason = mb_substr($reason, 0, 255);
        $this->updatedAt = $at;
    }

    public function revoke(User $actor, string $reason, ?\DateTimeImmutable $at = null): void
    {
        if (self::STATUS_APPROVED !== $this->status) {
            throw new \DomainException('Somente vínculos aprovados podem ser revogados.');
        }
        $reason = trim($reason);
        if ('' === $reason) {
            throw new \DomainException('Informe o motivo da revogação do vínculo.');
        }

        $at ??= new \DateTimeImmutable();
        $this->status = self::STATUS_REVOKED;
        $this->revokedAt = $at;
        $this->revokedBy = $actor;
        $this->revocationReason = mb_substr($reason, 0, 255);
        $this->updatedAt = $at;
    }

    public function isActiveAt(\DateTimeImmutable $at): bool
    {
        if (self::STATUS_APPROVED !== $this->status) {
            return false;
        }
        if (null !== $this->revokedAt && $this->revokedAt <= $at) {
            return false;
        }
        if (null !== $this->validFrom && $this->validFrom > $at) {
            return false;
        }
        if (null !== $this->validUntil && $this->validUntil <= $at) {
            return false;
        }

        return true;
    }

    public function effectiveStatusAt(\DateTimeImmutable $at): string
    {
        if (self::STATUS_APPROVED === $this->status && !$this->isActiveAt($at)) {
            return 'expired';
        }

        return $this->status;
    }
}
