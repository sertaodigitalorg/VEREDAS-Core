<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Entity\Operations;

use App\Entity\Education\AbstractEducationEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity]
#[ORM\Table(name: 'operations_vehicle')]
#[ORM\UniqueConstraint(name: 'uniq_operations_vehicle_plate', columns: ['plate'])]
#[ORM\UniqueConstraint(name: 'uniq_operations_vehicle_renavam', columns: ['renavam'])]
#[UniqueEntity(fields: ['plate'], message: 'Esta placa ja esta cadastrada.')]
#[UniqueEntity(fields: ['renavam'], message: 'Este RENAVAM ja esta cadastrado.', ignoreNull: true)]
class Vehicle extends AbstractEducationEntity
{
    /** @var list<string> */
    public const AVAILABLE_STATUSES = ['Ativo', 'Disponivel'];

    #[ORM\Column(type: Types::STRING, length: 20)]
    private string $plate = '';

    #[ORM\Column(type: Types::STRING, length: 40, nullable: true)]
    private ?string $prefix = null;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $model = '';

    #[ORM\Column(name: 'vehicle_type', type: Types::STRING, length: 40, nullable: true)]
    private ?string $vehicleType = null;

    #[ORM\Column(type: Types::INTEGER)]
    private int $capacity = 0;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $accessible = false;

    #[ORM\Column(type: Types::STRING, length: 40)]
    private string $operationalStatus = 'Ativo';

    #[ORM\Column(type: Types::STRING, length: 1, nullable: true)]
    private ?string $requiredCnhCategory = null;

    #[ORM\Column(name: 'assigned_department', type: Types::STRING, length: 120, nullable: true)]
    private ?string $assignedDepartment = null;

    #[ORM\Column(name: 'garage_location', type: Types::STRING, length: 160, nullable: true)]
    private ?string $garageLocation = null;

    #[ORM\Column(name: 'renavam', type: Types::STRING, length: 20, nullable: true)]
    private ?string $renavam = null;

    #[ORM\Column(name: 'crlv_expiry_date', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $crlvExpiryDate = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?TransportOperator $operator = null;

    public function getPlate(): string
    {
        return $this->plate;
    }

    public function setPlate(string $plate): void
    {
        $normalized = preg_replace('/[^A-Za-z0-9]/', '', trim($plate)) ?? '';
        $this->plate = mb_strtoupper($normalized);
    }

    public function getPrefix(): ?string
    {
        return $this->prefix;
    }

    public function setPrefix(?string $prefix): void
    {
        $this->prefix = $prefix;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function setModel(string $model): void
    {
        $this->model = $model;
    }

    public function getVehicleType(): ?string
    {
        return $this->vehicleType;
    }

    public function setVehicleType(?string $vehicleType): void
    {
        $normalized = null !== $vehicleType ? trim($vehicleType) : '';
        $this->vehicleType = '' !== $normalized ? $normalized : null;
    }

    public function getCapacity(): int
    {
        return $this->capacity;
    }

    public function setCapacity(int $capacity): void
    {
        $this->capacity = $capacity;
    }

    public function isAccessible(): bool
    {
        return $this->accessible;
    }

    public function setAccessible(bool $accessible): void
    {
        $this->accessible = $accessible;
    }

    public function getOperationalStatus(): string
    {
        return $this->operationalStatus;
    }

    public function setOperationalStatus(string $operationalStatus): void
    {
        $this->operationalStatus = $operationalStatus;
    }

    public function getRequiredCnhCategory(): ?string
    {
        return $this->requiredCnhCategory;
    }

    public function setRequiredCnhCategory(?string $requiredCnhCategory): void
    {
        $category = null === $requiredCnhCategory ? '' : strtoupper(trim($requiredCnhCategory));
        if ('' !== $category && !preg_match('/^[ABCDE]$/', $category)) {
            throw new \DomainException('Categoria exigida do veículo inválida.');
        }
        $this->requiredCnhCategory = '' === $category ? null : $category;
    }

    public function getAssignedDepartment(): ?string
    {
        return $this->assignedDepartment;
    }

    public function setAssignedDepartment(?string $assignedDepartment): void
    {
        $normalized = null !== $assignedDepartment ? trim($assignedDepartment) : '';
        $this->assignedDepartment = '' !== $normalized ? $normalized : null;
    }

    public function getGarageLocation(): ?string
    {
        return $this->garageLocation;
    }

    public function setGarageLocation(?string $garageLocation): void
    {
        $normalized = null !== $garageLocation ? trim($garageLocation) : '';
        $this->garageLocation = '' !== $normalized ? $normalized : null;
    }

    public function getRenavam(): ?string
    {
        return $this->renavam;
    }

    public function setRenavam(?string $renavam): void
    {
        $digits = null !== $renavam ? (preg_replace('/\D+/', '', $renavam) ?? '') : '';
        $this->renavam = '' !== $digits ? $digits : null;
    }

    public function getCrlvExpiryDate(): ?\DateTimeImmutable
    {
        return $this->crlvExpiryDate;
    }

    public function setCrlvExpiryDate(?\DateTimeImmutable $crlvExpiryDate): void
    {
        $this->crlvExpiryDate = $crlvExpiryDate;
    }

    public function getOperator(): ?TransportOperator
    {
        return $this->operator;
    }

    public function setOperator(?TransportOperator $operator): void
    {
        $this->operator = $operator;
    }

    public function isAvailableForOperation(?\DateTimeImmutable $referenceDate = null): bool
    {
        if (!$this->isActive() || !\in_array($this->operationalStatus, self::AVAILABLE_STATUSES, true)) {
            return false;
        }

        if (null !== $this->crlvExpiryDate) {
            $today = ($referenceDate ?? new \DateTimeImmutable())->setTime(0, 0);
            if ($this->crlvExpiryDate->setTime(0, 0) < $today) {
                return false;
            }
        }

        return true;
    }
}
