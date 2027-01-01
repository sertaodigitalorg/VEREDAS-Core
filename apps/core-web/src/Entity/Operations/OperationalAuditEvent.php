<?php

declare(strict_types=1);

namespace App\Entity\Operations;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Append-only operational and security audit event with sanitized metadata (no PII/secrets).
 */
#[ORM\Entity]
#[ORM\Table(name: 'operations_audit_event')]
#[ORM\Index(name: 'idx_operations_audit_event_occurred', columns: ['occurred_at'])]
#[ORM\Index(name: 'idx_operations_audit_event_category', columns: ['category'])]
class OperationalAuditEvent
{
    public const CATEGORY_CHANGE = 'change';
    public const CATEGORY_EXCEPTION = 'exception';
    public const CATEGORY_DEVICE = 'device';
    public const CATEGORY_SECURITY = 'security';
    public const CATEGORY_ACCESS = 'access';

    /** @var list<string> */
    public const ALLOWED_CATEGORIES = [
        self::CATEGORY_CHANGE,
        self::CATEGORY_EXCEPTION,
        self::CATEGORY_DEVICE,
        self::CATEGORY_SECURITY,
        self::CATEGORY_ACCESS,
    ];

    public const OUTCOME_SUCCESS = 'success';
    public const OUTCOME_DENIED = 'denied';
    public const OUTCOME_ERROR = 'error';

    /** @var list<string> */
    public const ALLOWED_OUTCOMES = [
        self::OUTCOME_SUCCESS,
        self::OUTCOME_DENIED,
        self::OUTCOME_ERROR,
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 32)]
    private string $category;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $action;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $actor;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $scope = null;

    #[ORM\Column(name: 'resource_type', type: Types::STRING, length: 64, nullable: true)]
    private ?string $resourceType = null;

    #[ORM\Column(name: 'resource_id', type: Types::STRING, length: 64, nullable: true)]
    private ?string $resourceId = null;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $outcome;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $metadata = null;

    #[ORM\Column(name: 'occurred_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $occurredAt;

    /**
     * @param array<string, mixed>|null $metadata
     */
    public function __construct(
        string $category,
        string $action,
        string $actor,
        string $outcome = self::OUTCOME_SUCCESS,
        ?string $scope = null,
        ?string $resourceType = null,
        ?string $resourceId = null,
        ?array $metadata = null,
        ?\DateTimeImmutable $occurredAt = null,
    ) {
        $normalizedCategory = mb_strtolower(trim($category));
        if (!\in_array($normalizedCategory, self::ALLOWED_CATEGORIES, true)) {
            throw new \InvalidArgumentException('Categoria de auditoria invalida.');
        }

        $normalizedOutcome = mb_strtolower(trim($outcome));
        if (!\in_array($normalizedOutcome, self::ALLOWED_OUTCOMES, true)) {
            throw new \InvalidArgumentException('Resultado de auditoria invalido.');
        }

        $cleanAction = trim($action);
        if ('' === $cleanAction) {
            throw new \InvalidArgumentException('Acao de auditoria obrigatoria.');
        }

        $cleanActor = trim($actor);
        $this->category = $normalizedCategory;
        $this->action = mb_substr($cleanAction, 0, 80);
        $this->actor = '' !== $cleanActor ? mb_substr($cleanActor, 0, 80) : 'anonymous';
        $this->outcome = $normalizedOutcome;
        $this->scope = null !== $scope && '' !== trim($scope) ? mb_substr(trim($scope), 0, 120) : null;
        $this->resourceType = null !== $resourceType && '' !== trim($resourceType) ? mb_substr(trim($resourceType), 0, 64) : null;
        $this->resourceId = null !== $resourceId && '' !== trim($resourceId) ? mb_substr(trim($resourceId), 0, 64) : null;
        $this->metadata = [] === $metadata ? null : $metadata;
        $this->occurredAt = $occurredAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getActor(): string
    {
        return $this->actor;
    }

    public function getScope(): ?string
    {
        return $this->scope;
    }

    public function getResourceType(): ?string
    {
        return $this->resourceType;
    }

    public function getResourceId(): ?string
    {
        return $this->resourceId;
    }

    public function getOutcome(): string
    {
        return $this->outcome;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getMetadata(): ?array
    {
        return $this->metadata;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
