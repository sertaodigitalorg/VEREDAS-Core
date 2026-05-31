<?php

namespace App\Entity\Health;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'health_professional')]
class HealthProfessional extends AbstractHealthEntity
{
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $fullName = '';

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $licenseNumber = '';

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $specialty = '';

    #[ORM\ManyToOne(targetEntity: HealthUnit::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?HealthUnit $healthUnit = null;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $shiftSchedule = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $status = '';

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function setFullName(string $fullName): void
    {
        $this->fullName = $fullName;
    }

    public function getLicenseNumber(): string
    {
        return $this->licenseNumber;
    }

    public function setLicenseNumber(string $licenseNumber): void
    {
        $this->licenseNumber = $licenseNumber;
    }

    public function getSpecialty(): string
    {
        return $this->specialty;
    }

    public function setSpecialty(string $specialty): void
    {
        $this->specialty = $specialty;
    }

    public function getHealthUnit(): ?HealthUnit
    {
        return $this->healthUnit;
    }

    public function setHealthUnit(?HealthUnit $healthUnit): void
    {
        $this->healthUnit = $healthUnit;
    }

    public function getShiftSchedule(): ?string
    {
        return $this->shiftSchedule;
    }

    public function setShiftSchedule(?string $shiftSchedule): void
    {
        $this->shiftSchedule = $shiftSchedule;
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