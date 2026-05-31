<?php

namespace App\Entity\Health;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'health_appointment')]
class Appointment extends AbstractHealthEntity
{
    #[ORM\ManyToOne(targetEntity: Patient::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Patient $patient = null;

    #[ORM\ManyToOne(targetEntity: HealthProfessional::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?HealthProfessional $professional = null;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $specialty = '';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $appointmentAt;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $appointmentType = '';

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $status = '';

    public function __construct()
    {
        parent::__construct();
        $this->appointmentAt = new \DateTimeImmutable();
    }

    public function getPatient(): ?Patient
    {
        return $this->patient;
    }

    public function setPatient(?Patient $patient): void
    {
        $this->patient = $patient;
    }

    public function getProfessional(): ?HealthProfessional
    {
        return $this->professional;
    }

    public function setProfessional(?HealthProfessional $professional): void
    {
        $this->professional = $professional;
    }

    public function getSpecialty(): string
    {
        return $this->specialty;
    }

    public function setSpecialty(string $specialty): void
    {
        $this->specialty = $specialty;
    }

    public function getAppointmentAt(): \DateTimeImmutable
    {
        return $this->appointmentAt;
    }

    public function setAppointmentAt(\DateTimeImmutable $appointmentAt): void
    {
        $this->appointmentAt = $appointmentAt;
    }

    public function getAppointmentType(): string
    {
        return $this->appointmentType;
    }

    public function setAppointmentType(string $appointmentType): void
    {
        $this->appointmentType = $appointmentType;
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