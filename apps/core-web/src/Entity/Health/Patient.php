<?php

namespace App\Entity\Health;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'health_patient')]
class Patient extends AbstractHealthEntity
{
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $fullName = '';

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $documentNumber = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $birthDate;

    #[ORM\ManyToOne(targetEntity: HealthUnit::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?HealthUnit $referenceUnit = null;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $primaryContact = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $status = '';

    public function __construct()
    {
        parent::__construct();
        $this->birthDate = new \DateTimeImmutable();
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function setFullName(string $fullName): void
    {
        $this->fullName = $fullName;
    }

    public function getDocumentNumber(): string
    {
        return $this->documentNumber;
    }

    public function setDocumentNumber(string $documentNumber): void
    {
        $this->documentNumber = $documentNumber;
    }

    public function getBirthDate(): \DateTimeImmutable
    {
        return $this->birthDate;
    }

    public function setBirthDate(\DateTimeImmutable $birthDate): void
    {
        $this->birthDate = $birthDate;
    }

    public function getReferenceUnit(): ?HealthUnit
    {
        return $this->referenceUnit;
    }

    public function setReferenceUnit(?HealthUnit $referenceUnit): void
    {
        $this->referenceUnit = $referenceUnit;
    }

    public function getPrimaryContact(): ?string
    {
        return $this->primaryContact;
    }

    public function setPrimaryContact(?string $primaryContact): void
    {
        $this->primaryContact = $primaryContact;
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