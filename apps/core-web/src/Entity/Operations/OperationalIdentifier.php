<?php

declare(strict_types=1);

namespace App\Entity\Operations;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Revokable operational identifier (QR, NFC, or RFID) linked to a vehicle or driver.
 * Used strictly for operational identification — NEVER as an authentication credential.
 */
#[ORM\Entity]
#[ORM\Table(name: 'operations_operational_identifier')]
#[ORM\UniqueConstraint(name: 'uniq_operations_operational_identifier_code', columns: ['code'])]
#[ORM\Index(name: 'idx_operations_identifier_vehicle', columns: ['vehicle_id'])]
#[ORM\Index(name: 'idx_operations_identifier_driver', columns: ['driver_id'])]
class OperationalIdentifier
{
    public const TYPE_QR = 'QR';
    public const TYPE_NFC = 'NFC';
    public const TYPE_RFID = 'RFID';

    /** @var list<string> */
    public const SUPPORTED_TYPES = [self::TYPE_QR, self::TYPE_NFC, self::TYPE_RFID];

    public const SUBJECT_VEHICLE = 'vehicle';
    public const SUBJECT_DRIVER = 'driver';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 128)]
    private string $code;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $type;

    #[ORM\Column(name: 'subject_type', type: Types::STRING, length: 16)]
    private string $subjectType;

    #[ORM\ManyToOne(targetEntity: Vehicle::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Vehicle $vehicle = null;

    #[ORM\ManyToOne(targetEntity: Driver::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Driver $driver = null;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $label = null;

    #[ORM\Column(name: 'is_active', type: Types::BOOLEAN)]
    private bool $isActive = true;

    #[ORM\Column(name: 'issued_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $issuedAt;

    #[ORM\Column(name: 'issued_by', type: Types::STRING, length: 80, nullable: true)]
    private ?string $issuedBy = null;

    #[ORM\Column(name: 'revoked_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\Column(name: 'revoked_by', type: Types::STRING, length: 80, nullable: true)]
    private ?string $revokedBy = null;

    #[ORM\Column(name: 'revocation_reason', type: Types::STRING, length: 255, nullable: true)]
    private ?string $revocationReason = null;

    public function __construct(
        string $code,
        string $type,
        string $subjectType,
        ?Vehicle $vehicle = null,
        ?Driver $driver = null,
        ?string $label = null,
        ?string $issuedBy = null,
    ) {
        $normalizedType = mb_strtoupper(trim($type));
        if (!\in_array($normalizedType, self::SUPPORTED_TYPES, true)) {
            throw new \InvalidArgumentException('Tipo de identificador nao suportado. Use QR, NFC ou RFID.');
        }

        $normalizedCode = self::normalizeCode($code);
        if ('' === $normalizedCode || mb_strlen($normalizedCode) > 128) {
            throw new \InvalidArgumentException('Codigo do identificador invalido.');
        }

        if (self::SUBJECT_VEHICLE === $subjectType) {
            if (!$vehicle instanceof Vehicle || null !== $driver) {
                throw new \InvalidArgumentException('Identificador de veiculo exige exatamente um veiculo vinculado.');
            }
        } elseif (self::SUBJECT_DRIVER === $subjectType) {
            if (!$driver instanceof Driver || null !== $vehicle) {
                throw new \InvalidArgumentException('Identificador de motorista exige exatamente um motorista vinculado.');
            }
        } else {
            throw new \InvalidArgumentException('Alvo de identificador invalido.');
        }

        $this->code = $normalizedCode;
        $this->type = $normalizedType;
        $this->subjectType = $subjectType;
        $this->vehicle = $vehicle;
        $this->driver = $driver;
        $this->label = null !== $label && '' !== trim($label) ? trim($label) : null;
        $this->issuedBy = null !== $issuedBy && '' !== trim($issuedBy) ? trim($issuedBy) : null;
        $this->issuedAt = new \DateTimeImmutable();
    }

    public static function normalizeCode(string $code): string
    {
        $clean = preg_replace('/[^A-Za-z0-9:_-]/', '', trim($code)) ?? '';

        return mb_strtoupper($clean);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getSubjectType(): string
    {
        return $this->subjectType;
    }

    public function getVehicle(): ?Vehicle
    {
        return $this->vehicle;
    }

    public function getDriver(): ?Driver
    {
        return $this->driver;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function isUsable(): bool
    {
        return $this->isActive && null === $this->revokedAt;
    }

    public function getIssuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function getIssuedBy(): ?string
    {
        return $this->issuedBy;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function getRevokedBy(): ?string
    {
        return $this->revokedBy;
    }

    public function getRevocationReason(): ?string
    {
        return $this->revocationReason;
    }

    public function revoke(string $reason, ?string $revokedBy = null): void
    {
        $cleanReason = trim($reason);
        if ('' === $cleanReason) {
            throw new \InvalidArgumentException('Informe o motivo da revogacao do identificador.');
        }

        $this->isActive = false;
        $this->revokedAt = new \DateTimeImmutable();
        $this->revokedBy = null !== $revokedBy && '' !== trim($revokedBy) ? trim($revokedBy) : null;
        $this->revocationReason = mb_substr($cleanReason, 0, 255);
    }
}
