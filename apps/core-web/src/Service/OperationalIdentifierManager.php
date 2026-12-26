<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Operations\Driver;
use App\Entity\Operations\OperationalIdentifier;
use App\Entity\Operations\Vehicle;
use Doctrine\ORM\EntityManagerInterface;

final class OperationalIdentifierManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function issueForVehicle(
        Vehicle $vehicle,
        string $type,
        ?string $code = null,
        ?string $label = null,
        ?string $issuedBy = null,
    ): OperationalIdentifier {
        $resolvedCode = $this->resolveOrGenerateCode($type, $code);
        $identifier = new OperationalIdentifier(
            code: $resolvedCode,
            type: $type,
            subjectType: OperationalIdentifier::SUBJECT_VEHICLE,
            vehicle: $vehicle,
            label: $label,
            issuedBy: $issuedBy,
        );

        $this->entityManager->persist($identifier);
        $this->entityManager->flush();

        return $identifier;
    }

    public function issueForDriver(
        Driver $driver,
        string $type,
        ?string $code = null,
        ?string $label = null,
        ?string $issuedBy = null,
    ): OperationalIdentifier {
        $resolvedCode = $this->resolveOrGenerateCode($type, $code);
        $identifier = new OperationalIdentifier(
            code: $resolvedCode,
            type: $type,
            subjectType: OperationalIdentifier::SUBJECT_DRIVER,
            driver: $driver,
            label: $label,
            issuedBy: $issuedBy,
        );

        $this->entityManager->persist($identifier);
        $this->entityManager->flush();

        return $identifier;
    }

    public function revoke(
        OperationalIdentifier $identifier,
        string $reason,
        ?string $revokedBy = null,
    ): OperationalIdentifier {
        $identifier->revoke($reason, $revokedBy);
        $this->entityManager->flush();

        return $identifier;
    }

    public function buildQrPayload(OperationalIdentifier $identifier): string
    {
        return sprintf('veredas://id/v1/%s/%s', $identifier->getType(), $identifier->getCode());
    }

    /**
     * Resolves an active QR/NFC/RFID identifier or normalized vehicle plate.
     * Always returns authenticationGranted=false (operational lookup only, never authentication).
     *
     * @return array<string, mixed>|null
     */
    public function resolveByCodeOrPlate(string $query): ?array
    {
        $raw = trim($query);
        if ('' === $raw) {
            return null;
        }

        // Accept canonical QR URI veredas://id/v1/<TYPE>/<CODE>
        if (1 === preg_match('#^veredas://id/v1/(QR|NFC|RFID)/([A-Za-z0-9:_-]+)$#i', $raw, $matches)) {
            $raw = $matches[2];
        }

        $normalizedCode = OperationalIdentifier::normalizeCode($raw);
        if ('' !== $normalizedCode) {
            $identifier = $this->entityManager->getRepository(OperationalIdentifier::class)->findOneBy([
                'code' => $normalizedCode,
            ]);
            if ($identifier instanceof OperationalIdentifier) {
                if (!$identifier->isUsable()) {
                    return null;
                }

                return [
                    'kind' => 'identifier',
                    'authenticationGranted' => false,
                    'identifier' => [
                        'id' => $identifier->getId(),
                        'code' => $identifier->getCode(),
                        'type' => $identifier->getType(),
                        'subjectType' => $identifier->getSubjectType(),
                        'label' => $identifier->getLabel(),
                        'qrPayload' => $this->buildQrPayload($identifier),
                    ],
                    'vehicle' => null !== $identifier->getVehicle() ? [
                        'id' => $identifier->getVehicle()->getId(),
                        'plate' => $identifier->getVehicle()->getPlate(),
                        'model' => $identifier->getVehicle()->getModel(),
                        'operationalStatus' => $identifier->getVehicle()->getOperationalStatus(),
                    ] : null,
                    'driver' => null !== $identifier->getDriver() ? [
                        'id' => $identifier->getDriver()->getId(),
                        'fullName' => $identifier->getDriver()->getFullName(),
                        'status' => $identifier->getDriver()->getStatus(),
                    ] : null,
                ];
            }
        }

        // Fallback: normalized vehicle plate lookup
        $normalizedPlate = mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw) ?? '');
        if ('' !== $normalizedPlate) {
            $vehicle = $this->entityManager->getRepository(Vehicle::class)->findOneBy([
                'plate' => $normalizedPlate,
            ]);
            if ($vehicle instanceof Vehicle && $vehicle->isActive()) {
                return [
                    'kind' => 'plate',
                    'authenticationGranted' => false,
                    'identifier' => null,
                    'vehicle' => [
                        'id' => $vehicle->getId(),
                        'plate' => $vehicle->getPlate(),
                        'model' => $vehicle->getModel(),
                        'operationalStatus' => $vehicle->getOperationalStatus(),
                    ],
                    'driver' => null,
                ];
            }
        }

        return null;
    }

    private function resolveOrGenerateCode(string $type, ?string $code): string
    {
        $normalizedType = mb_strtoupper(trim($type));
        if (null !== $code && '' !== trim($code)) {
            return OperationalIdentifier::normalizeCode($code);
        }

        if (OperationalIdentifier::TYPE_QR === $normalizedType) {
            return 'QR-'.mb_strtoupper(bin2hex(random_bytes(8)));
        }

        throw new \InvalidArgumentException('Informe o codigo fisico da tag NFC/RFID.');
    }
}
