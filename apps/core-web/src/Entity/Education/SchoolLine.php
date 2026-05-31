<?php

namespace App\Entity\Education;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'education_school_line')]
class SchoolLine extends AbstractEducationEntity
{
    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $lineCode = '';

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $description = '';

    #[ORM\ManyToOne(targetEntity: School::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?School $school = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $defaultVehicle = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $primaryDriver = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $primaryMonitor = null;

    public function getLineCode(): string
    {
        return $this->lineCode;
    }

    public function setLineCode(string $lineCode): void
    {
        $this->lineCode = $lineCode;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    public function getSchool(): ?School
    {
        return $this->school;
    }

    public function setSchool(?School $school): void
    {
        $this->school = $school;
    }

    public function getDefaultVehicle(): ?string
    {
        return $this->defaultVehicle;
    }

    public function setDefaultVehicle(?string $defaultVehicle): void
    {
        $this->defaultVehicle = $defaultVehicle;
    }

    public function getPrimaryDriver(): ?string
    {
        return $this->primaryDriver;
    }

    public function setPrimaryDriver(?string $primaryDriver): void
    {
        $this->primaryDriver = $primaryDriver;
    }

    public function getPrimaryMonitor(): ?string
    {
        return $this->primaryMonitor;
    }

    public function setPrimaryMonitor(?string $primaryMonitor): void
    {
        $this->primaryMonitor = $primaryMonitor;
    }
}