<?php

namespace App\Entity\Education;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'education_shift')]
class Shift extends AbstractEducationEntity
{
    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $name = '';

    #[ORM\Column(type: Types::STRING, length: 10)]
    private string $startTime = '';

    #[ORM\Column(type: Types::STRING, length: 10)]
    private string $endTime = '';

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $toleranceMinutes = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $journeyType = '';

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getStartTime(): string
    {
        return $this->startTime;
    }

    public function setStartTime(string $startTime): void
    {
        $this->startTime = $startTime;
    }

    public function getEndTime(): string
    {
        return $this->endTime;
    }

    public function setEndTime(string $endTime): void
    {
        $this->endTime = $endTime;
    }

    public function getToleranceMinutes(): ?int
    {
        return $this->toleranceMinutes;
    }

    public function setToleranceMinutes(?int $toleranceMinutes): void
    {
        $this->toleranceMinutes = $toleranceMinutes;
    }

    public function getJourneyType(): string
    {
        return $this->journeyType;
    }

    public function setJourneyType(string $journeyType): void
    {
        $this->journeyType = $journeyType;
    }
}