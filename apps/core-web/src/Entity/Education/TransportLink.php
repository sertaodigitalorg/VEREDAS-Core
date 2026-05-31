<?php

namespace App\Entity\Education;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'education_transport_link')]
class TransportLink extends AbstractEducationEntity
{
    #[ORM\ManyToOne(targetEntity: Student::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Student $student = null;

    #[ORM\ManyToOne(targetEntity: Guardian::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Guardian $guardian = null;

    #[ORM\ManyToOne(targetEntity: SchoolLine::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?SchoolLine $line = null;

    #[ORM\ManyToOne(targetEntity: SchoolStop::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?SchoolStop $stop = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $serviceType = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    public function getStudent(): ?Student
    {
        return $this->student;
    }

    public function setStudent(?Student $student): void
    {
        $this->student = $student;
    }

    public function getGuardian(): ?Guardian
    {
        return $this->guardian;
    }

    public function setGuardian(?Guardian $guardian): void
    {
        $this->guardian = $guardian;
    }

    public function getLine(): ?SchoolLine
    {
        return $this->line;
    }

    public function setLine(?SchoolLine $line): void
    {
        $this->line = $line;
    }

    public function getStop(): ?SchoolStop
    {
        return $this->stop;
    }

    public function setStop(?SchoolStop $stop): void
    {
        $this->stop = $stop;
    }

    public function getServiceType(): string
    {
        return $this->serviceType;
    }

    public function setServiceType(string $serviceType): void
    {
        $this->serviceType = $serviceType;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): void
    {
        $this->notes = $notes;
    }
}