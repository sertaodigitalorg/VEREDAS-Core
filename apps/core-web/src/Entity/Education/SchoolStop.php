<?php

namespace App\Entity\Education;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'education_school_stop')]
class SchoolStop extends AbstractEducationEntity
{
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $name = '';

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $address = null;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $geoReference = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $boardingRule = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $status = '';

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): void
    {
        $this->address = $address;
    }

    public function getGeoReference(): ?string
    {
        return $this->geoReference;
    }

    public function setGeoReference(?string $geoReference): void
    {
        $this->geoReference = $geoReference;
    }

    public function getBoardingRule(): ?string
    {
        return $this->boardingRule;
    }

    public function setBoardingRule(?string $boardingRule): void
    {
        $this->boardingRule = $boardingRule;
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