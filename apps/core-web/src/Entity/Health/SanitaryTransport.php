<?php

namespace App\Entity\Health;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'health_sanitary_transport')]
class SanitaryTransport extends AbstractHealthEntity
{
    #[ORM\ManyToOne(targetEntity: Patient::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Patient $patient = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $origin = '';

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $destination = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $transportDate;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $vehicle = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $priority = '';

    public function __construct()
    {
        parent::__construct();
        $this->transportDate = new \DateTimeImmutable();
    }

    public function getPatient(): ?Patient
    {
        return $this->patient;
    }

    public function setPatient(?Patient $patient): void
    {
        $this->patient = $patient;
    }

    public function getOrigin(): string
    {
        return $this->origin;
    }

    public function setOrigin(string $origin): void
    {
        $this->origin = $origin;
    }

    public function getDestination(): string
    {
        return $this->destination;
    }

    public function setDestination(string $destination): void
    {
        $this->destination = $destination;
    }

    public function getTransportDate(): \DateTimeImmutable
    {
        return $this->transportDate;
    }

    public function setTransportDate(\DateTimeImmutable $transportDate): void
    {
        $this->transportDate = $transportDate;
    }

    public function getVehicle(): ?string
    {
        return $this->vehicle;
    }

    public function setVehicle(?string $vehicle): void
    {
        $this->vehicle = $vehicle;
    }

    public function getPriority(): string
    {
        return $this->priority;
    }

    public function setPriority(string $priority): void
    {
        $this->priority = $priority;
    }
}