<?php

namespace App\Entity\Education;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'education_class_group')]
class ClassGroup extends AbstractEducationEntity
{
    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $code = '';

    #[ORM\ManyToOne(targetEntity: School::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?School $school = null;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $stage = '';

    #[ORM\ManyToOne(targetEntity: Shift::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Shift $shift = null;

    #[ORM\Column(type: Types::INTEGER)]
    private int $capacity = 0;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $leadTeacher = null;

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): void
    {
        $this->code = $code;
    }

    public function getSchool(): ?School
    {
        return $this->school;
    }

    public function setSchool(?School $school): void
    {
        $this->school = $school;
    }

    public function getStage(): string
    {
        return $this->stage;
    }

    public function setStage(string $stage): void
    {
        $this->stage = $stage;
    }

    public function getShift(): ?Shift
    {
        return $this->shift;
    }

    public function setShift(?Shift $shift): void
    {
        $this->shift = $shift;
    }

    public function getCapacity(): int
    {
        return $this->capacity;
    }

    public function setCapacity(int $capacity): void
    {
        $this->capacity = $capacity;
    }

    public function getLeadTeacher(): ?string
    {
        return $this->leadTeacher;
    }

    public function setLeadTeacher(?string $leadTeacher): void
    {
        $this->leadTeacher = $leadTeacher;
    }
}