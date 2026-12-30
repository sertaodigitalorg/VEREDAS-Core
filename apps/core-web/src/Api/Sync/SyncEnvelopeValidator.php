<?php

namespace App\Api\Sync;

use App\Entity\SyncEvent;

/**
 * Validates versioned Edge-Core sync envelopes and computes canonical SHA-256 content hashes.
 */
final class SyncEnvelopeValidator
{
    public const CONTRACT_VERSION = '1.0';

    /** @var list<string> */
    private const SUPPORTED_VERSIONS = [self::CONTRACT_VERSION];

    /** @var list<string> */
    private const ALLOWED_KEYS = [
        'contractVersion',
        'eventId',
        'event',
        'edgeId',
        'occurredAt',
        'aggregateType',
        'aggregateId',
        'traceId',
        'payload',
        'context',
    ];

    /** @var list<string> */
    private const REQUIRED_KEYS = ['eventId', 'event', 'edgeId', 'occurredAt', 'payload'];

    private const ISO8601_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/';

    /**
     * @param array<mixed> $payload
     *
     * @return array{
     *   error?: string,
     *   contractVersion?: string,
     *   eventId?: string,
     *   event?: string,
     *   edgeId?: string,
     *   occurredAt?: \DateTimeImmutable,
     *   aggregateType?: ?string,
     *   aggregateId?: ?string,
     *   traceId?: ?string,
     *   payload?: array<string, mixed>,
     *   context?: ?array<string, mixed>,
     *   contentHash?: string
     * }
     */
    public function validate(array $payload): array
    {
        if ([] !== $payload && array_is_list($payload)) {
            return ['error' => 'Envelope de sincronizacao deve ser um objeto JSON.'];
        }

        foreach (array_keys($payload) as $key) {
            if (!\is_string($key) || !\in_array($key, self::ALLOWED_KEYS, true)) {
                return ['error' => sprintf('Campo nao permitido pelo contrato de sincronizacao: %s.', (string) $key)];
            }
        }

        $contractVersion = self::CONTRACT_VERSION;
        if (\array_key_exists('contractVersion', $payload)) {
            if (!\is_string($payload['contractVersion']) || !\in_array($payload['contractVersion'], self::SUPPORTED_VERSIONS, true)) {
                return ['error' => sprintf('Versao de contrato nao suportada. Versoes aceitas: %s.', implode(', ', self::SUPPORTED_VERSIONS))];
            }
            $contractVersion = $payload['contractVersion'];
        }

        foreach (self::REQUIRED_KEYS as $requiredField) {
            if (!\array_key_exists($requiredField, $payload)) {
                return ['error' => sprintf('Campo obrigatorio ausente: %s.', $requiredField)];
            }
        }

        foreach (['eventId' => 191, 'event' => 120, 'edgeId' => 120] as $field => $maxLen) {
            if (!\is_string($payload[$field])) {
                return ['error' => sprintf('Campo %s deve ser string.', $field)];
            }
            $trimmed = trim($payload[$field]);
            if ('' === $trimmed || mb_strlen($trimmed) > $maxLen) {
                return ['error' => sprintf('Campo %s deve ter entre 1 e %d caracteres.', $field, $maxLen)];
            }
        }

        if (!\is_string($payload['occurredAt']) || 1 !== preg_match(self::ISO8601_PATTERN, $payload['occurredAt'])) {
            return ['error' => 'Campo occurredAt invalido. Utilize formato ISO 8601 com fuso horario (ex.: 2026-12-18T18:00:00Z).'];
        }

        try {
            $occurredAt = (new \DateTimeImmutable($payload['occurredAt']))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return ['error' => 'Campo occurredAt invalido. Utilize um valor date-time ISO 8601.'];
        }

        if (!\is_array($payload['payload']) || ([] !== $payload['payload'] && array_is_list($payload['payload']))) {
            return ['error' => 'O campo payload deve ser um objeto JSON.'];
        }

        $context = null;
        if (\array_key_exists('context', $payload) && null !== $payload['context']) {
            if (!\is_array($payload['context']) || ([] !== $payload['context'] && array_is_list($payload['context']))) {
                return ['error' => 'O campo context deve ser um objeto JSON.'];
            }
            $context = $payload['context'];
        }

        $aggregateType = null;
        if (\array_key_exists('aggregateType', $payload) && null !== $payload['aggregateType']) {
            if (!\is_string($payload['aggregateType']) || '' === trim($payload['aggregateType']) || mb_strlen(trim($payload['aggregateType'])) > 120) {
                return ['error' => 'Campo aggregateType invalido.'];
            }
            $aggregateType = trim($payload['aggregateType']);
        }

        $aggregateId = null;
        if (\array_key_exists('aggregateId', $payload) && null !== $payload['aggregateId']) {
            if (!\is_string($payload['aggregateId']) && !\is_int($payload['aggregateId'])) {
                return ['error' => 'Campo aggregateId deve ser string ou inteiro.'];
            }
            $aggregateId = trim((string) $payload['aggregateId']);
            if ('' === $aggregateId || mb_strlen($aggregateId) > 120) {
                return ['error' => 'Campo aggregateId invalido.'];
            }
        }

        $traceId = null;
        if (\array_key_exists('traceId', $payload) && null !== $payload['traceId']) {
            if (!\is_string($payload['traceId']) || '' === trim($payload['traceId']) || mb_strlen(trim($payload['traceId'])) > 120) {
                return ['error' => 'Campo traceId invalido.'];
            }
            $traceId = trim($payload['traceId']);
        }

        $normalized = [
            'contractVersion' => $contractVersion,
            'eventId' => trim($payload['eventId']),
            'event' => trim($payload['event']),
            'edgeId' => trim($payload['edgeId']),
            'occurredAt' => $occurredAt,
            'aggregateType' => $aggregateType,
            'aggregateId' => $aggregateId,
            'traceId' => $traceId,
            'payload' => $payload['payload'],
            'context' => $context,
        ];

        $normalized['contentHash'] = $this->computeHash(
            $normalized['eventId'],
            $normalized['event'],
            $normalized['edgeId'],
            $normalized['occurredAt'],
            $normalized['aggregateType'],
            $normalized['aggregateId'],
            $normalized['traceId'],
            $normalized['payload'],
            $normalized['context'],
        );

        return $normalized;
    }

    public function fingerprintEntity(SyncEvent $event): string
    {
        $storedHash = $event->getContentHash();
        if (null !== $storedHash && '' !== $storedHash) {
            return $storedHash;
        }

        // Legacy rows have no content_hash and occurred_at has no timezone.
        // Reinterpret its wall-clock value as UTC, matching fingerprintRow(),
        // without converting the stored historical value.
        $legacyOccurredAt = new \DateTimeImmutable(
            $event->getOccurredAt()->format('Y-m-d H:i:s.u'),
            new \DateTimeZone('UTC'),
        );

        return $this->computeHash(
            $event->getEventId(),
            $event->getEventName(),
            $event->getEdgeId(),
            $legacyOccurredAt,
            $event->getAggregateType(),
            $event->getAggregateId(),
            $event->getTraceId(),
            $event->getPayload(),
            $event->getContext(),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    public function fingerprintRow(array $row): string
    {
        if (isset($row['content_hash']) && \is_string($row['content_hash']) && '' !== $row['content_hash']) {
            return $row['content_hash'];
        }

        $payload = \is_string($row['payload'] ?? null)
            ? (json_decode($row['payload'], true) ?? [])
            : (\is_array($row['payload'] ?? null) ? $row['payload'] : []);
        $context = \is_string($row['context'] ?? null)
            ? json_decode($row['context'], true)
            : (\is_array($row['context'] ?? null) ? $row['context'] : null);

        return $this->computeHash(
            (string) ($row['event_id'] ?? ''),
            (string) ($row['event_name'] ?? ''),
            (string) ($row['edge_id'] ?? ''),
            new \DateTimeImmutable((string) ($row['occurred_at'] ?? 'now'), new \DateTimeZone('UTC')),
            isset($row['aggregate_type']) ? (string) $row['aggregate_type'] : null,
            isset($row['aggregate_id']) ? (string) $row['aggregate_id'] : null,
            isset($row['trace_id']) ? (string) $row['trace_id'] : null,
            \is_array($payload) ? $payload : [],
            \is_array($context) ? $context : null,
        );
    }

    /**
     * @param array<mixed>  $payload
     * @param ?array<mixed> $context
     */
    private function computeHash(
        string $eventId,
        string $eventName,
        string $edgeId,
        \DateTimeImmutable $occurredAt,
        ?string $aggregateType,
        ?string $aggregateId,
        ?string $traceId,
        array $payload,
        ?array $context,
    ): string {
        $canonical = [
            'eventId' => $eventId,
            'event' => $eventName,
            'edgeId' => $edgeId,
            'occurredAt' => $occurredAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),
            'aggregateType' => $aggregateType,
            'aggregateId' => $aggregateId,
            'traceId' => $traceId,
            'payload' => $this->canonicalize($payload),
            'context' => null === $context ? null : $this->canonicalize($context),
        ];

        return hash('sha256', json_encode($canonical, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map($this->canonicalize(...), $value);
        }

        ksort($value);
        foreach ($value as $k => $v) {
            $value[$k] = $this->canonicalize($v);
        }

        return $value;
    }
}
