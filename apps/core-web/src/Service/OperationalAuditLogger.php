<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Operations\OperationalAuditEvent;
use Doctrine\ORM\EntityManagerInterface;

final class OperationalAuditLogger
{
    /** @var list<string> */
    private const SENSITIVE_KEY_PATTERNS = [
        'password',
        'secret',
        'token',
        'authorization',
        'cookie',
        'cpf',
        'cnh',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function record(
        string $category,
        string $action,
        string $actor,
        string $outcome = OperationalAuditEvent::OUTCOME_SUCCESS,
        ?string $scope = null,
        ?string $resourceType = null,
        ?string $resourceId = null,
        array $metadata = [],
        ?\DateTimeImmutable $occurredAt = null,
    ): OperationalAuditEvent {
        $sanitized = [] !== $metadata ? $this->sanitizeMetadata($metadata) : null;
        $event = new OperationalAuditEvent(
            category: $category,
            action: $action,
            actor: $actor,
            outcome: $outcome,
            scope: $scope,
            resourceType: $resourceType,
            resourceId: $resourceId,
            metadata: $sanitized,
            occurredAt: $occurredAt,
        );

        $this->entityManager->persist($event);
        $this->entityManager->flush();

        return $event;
    }

    /**
     * Recursively redacts sensitive keys (secrets, tokens, PII) from audit metadata.
     *
     * @param array<string, mixed> $metadata
     *
     * @return array<string, mixed>
     */
    public function sanitizeMetadata(array $metadata): array
    {
        $clean = [];
        foreach ($metadata as $key => $value) {
            $normalizedKey = mb_strtolower((string) $key);
            if ($this->isSensitiveKey($normalizedKey)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }

            if (\is_array($value)) {
                $clean[$key] = $this->sanitizeMetadata($value);
                continue;
            }

            $clean[$key] = $value;
        }

        return $clean;
    }

    /**
     * @return list<OperationalAuditEvent>
     */
    public function recent(?string $category = null, ?string $outcome = null, int $limit = 50): array
    {
        $boundedLimit = max(1, min(200, $limit));
        $qb = $this->entityManager->getRepository(OperationalAuditEvent::class)
            ->createQueryBuilder('e')
            ->orderBy('e.id', 'DESC')
            ->setMaxResults($boundedLimit);

        if (null !== $category && '' !== trim($category)) {
            $qb->andWhere('e.category = :category')
                ->setParameter('category', mb_strtolower(trim($category)));
        }

        if (null !== $outcome && '' !== trim($outcome)) {
            $qb->andWhere('e.outcome = :outcome')
                ->setParameter('outcome', mb_strtolower(trim($outcome)));
        }

        /** @var list<OperationalAuditEvent> $events */
        $events = $qb->getQuery()->getResult();

        return $events;
    }

    private function isSensitiveKey(string $key): bool
    {
        foreach (self::SENSITIVE_KEY_PATTERNS as $pattern) {
            if (str_contains($key, $pattern)) {
                return true;
            }
        }

        return false;
    }
}
