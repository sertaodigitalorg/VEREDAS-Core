<?php

namespace App\Entity\Education;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'education_student')]
class Student extends AbstractEducationEntity
{
    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $codeInternal = '';

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $fullName = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $birthDate = null;

    #[ORM\ManyToOne(targetEntity: School::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?School $school = null;

    #[ORM\ManyToOne(targetEntity: ClassGroup::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?ClassGroup $classGroup = null;

    #[ORM\ManyToOne(targetEntity: Shift::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Shift $shift = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $enrollmentStatus = '';

    public function getCodeInternal(): string
    {
        return $this->codeInternal;
    }

    public function setCodeInternal(string $codeInternal): void
    {
        $this->codeInternal = $codeInternal;
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function setFullName(string $fullName): void
    {
        $this->fullName = $fullName;
    }

    public function getBirthDate(): ?\DateTimeImmutable
    {
        return $this->birthDate;
    }

    public function setBirthDate(?\DateTimeImmutable $birthDate): void
    {
        $this->birthDate = $birthDate;
    }

    public function getSchool(): ?School
    {
        return $this->school;
    }

    public function setSchool(?School $school): void
    {
        $this->school = $school;
    }

    public function getClassGroup(): ?ClassGroup
    {
        return $this->classGroup;
    }

    public function setClassGroup(?ClassGroup $classGroup): void
    {
        $this->classGroup = $classGroup;
    }

    public function getShift(): ?Shift
    {
        return $this->shift;
    }

    public function setShift(?Shift $shift): void
    {
        $this->shift = $shift;
    }

    public function getEnrollmentStatus(): string
    {
        return $this->enrollmentStatus;
    }

    public function setEnrollmentStatus(string $enrollmentStatus): void
    {
        $this->enrollmentStatus = $enrollmentStatus;
    }
}