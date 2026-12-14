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

#[ORM\Entity]
#[ORM\Table(name: 'operations_vehicle')]
#[ORM\UniqueConstraint(name: 'uniq_operations_vehicle_plate', columns: ['plate'])]
class Vehicle extends AbstractEducationEntity
{
    #[ORM\Column(type: Types::STRING, length: 20)]
    private string $plate = '';

    #[ORM\Column(type: Types::STRING, length: 40, nullable: true)]
    private ?string $prefix = null;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $model = '';

    #[ORM\Column(type: Types::INTEGER)]
    private int $capacity = 0;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $accessible = false;

    #[ORM\Column(type: Types::STRING, length: 40)]
    private string $operationalStatus = 'Ativo';

    #[ORM\Column(type: Types::STRING, length: 1, nullable: true)]
    private ?string $requiredCnhCategory = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?TransportOperator $operator = null;

    public function getPlate(): string
    {
        return $this->plate;
    }

    public function setPlate(string $plate): void
    {
        $this->plate = $plate;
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

    public function getOperator(): ?TransportOperator
    {
        return $this->operator;
    }

    public function setOperator(?TransportOperator $operator): void
    {
        $this->operator = $operator;
    }
}
