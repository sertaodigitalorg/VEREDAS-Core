<?php

namespace App\Entity\Education;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'education_academic_calendar')]
class AcademicCalendar extends AbstractEducationEntity
{
    #[ORM\Column(type: Types::INTEGER)]
    private int $schoolYear = 0;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $dayDate = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $dayType = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $appliesNetworkWide = true;

    public function getSchoolYear(): int
    {
        return $this->schoolYear;
    }

    public function setSchoolYear(int $schoolYear): void
    {
        $this->schoolYear = $schoolYear;
    }

    public function getDayDate(): ?\DateTimeImmutable
    {
        return $this->dayDate;
    }

    public function setDayDate(?\DateTimeImmutable $dayDate): void
    {
        $this->dayDate = $dayDate;
    }

    public function getDayType(): string
    {
        return $this->dayType;
    }

    public function setDayType(string $dayType): void
    {
        $this->dayType = $dayType;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): void
    {
        $this->notes = $notes;
    }

    public function isAppliesNetworkWide(): bool
    {
        return $this->appliesNetworkWide;
    }

    public function setAppliesNetworkWide(bool $appliesNetworkWide): void
    {
        $this->appliesNetworkWide = $appliesNetworkWide;
    }
}