<?php

namespace App\Entity\Health;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'health_unit')]
class HealthUnit extends AbstractHealthEntity
{
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $unitName = '';

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $cnesCode = '';

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $address = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $managerName = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $unitType = '';

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $status = '';

    public function getUnitName(): string
    {
        return $this->unitName;
    }

    public function setUnitName(string $unitName): void
    {
        $this->unitName = $unitName;
    }

    public function getCnesCode(): string
    {
        return $this->cnesCode;
    }

    public function setCnesCode(string $cnesCode): void
    {
        $this->cnesCode = $cnesCode;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): void
    {
        $this->address = $address;
    }

    public function getManagerName(): ?string
    {
        return $this->managerName;
    }

    public function setManagerName(?string $managerName): void
    {
        $this->managerName = $managerName;
    }

    public function getUnitType(): string
    {
        return $this->unitType;
    }

    public function setUnitType(string $unitType): void
    {
        $this->unitType = $unitType;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }
}