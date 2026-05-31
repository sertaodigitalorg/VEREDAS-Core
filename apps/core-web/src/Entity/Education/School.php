<?php

namespace App\Entity\Education;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'education_school')]
class School extends AbstractEducationEntity
{
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $unitName = '';

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $inepCode = '';

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $address = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $network = '';

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $managerName = null;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $geoReference = null;

    public function getUnitName(): string
    {
        return $this->unitName;
    }

    public function setUnitName(string $unitName): void
    {
        $this->unitName = $unitName;
    }

    public function getInepCode(): string
    {
        return $this->inepCode;
    }

    public function setInepCode(string $inepCode): void
    {
        $this->inepCode = $inepCode;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): void
    {
        $this->address = $address;
    }

    public function getNetwork(): string
    {
        return $this->network;
    }

    public function setNetwork(string $network): void
    {
        $this->network = $network;
    }

    public function getManagerName(): ?string
    {
        return $this->managerName;
    }

    public function setManagerName(?string $managerName): void
    {
        $this->managerName = $managerName;
    }

    public function getGeoReference(): ?string
    {
        return $this->geoReference;
    }

    public function setGeoReference(?string $geoReference): void
    {
        $this->geoReference = $geoReference;
    }
}