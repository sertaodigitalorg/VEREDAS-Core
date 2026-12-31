<?php

namespace App\Entity\Education;

use App\Entity\Organization\Organization;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'education_student_boarding_event')]
#[ORM\Index(name: 'idx_edu_boarding_student', columns: ['student_id'])]
#[ORM\Index(name: 'idx_edu_boarding_line', columns: ['school_line_id'])]
#[ORM\Index(name: 'idx_edu_boarding_org', columns: ['organization_id'])]
#[ORM\Index(name: 'idx_edu_boarding_student_date', columns: ['student_id', 'service_date', 'leg'])]
#[ORM\UniqueConstraint(name: 'uniq_edu_boarding_source_event', columns: ['source_event_id'])]
class StudentBoardingEvent
{
    final public const LEG_OUTBOUND = 'outbound';
    final public const LEG_RETURN = 'return';

    final public const TYPE_BOARDED = 'boarded';
    final public const TYPE_ALIGHTED = 'alighted';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Student::class)]
    #[ORM\JoinColumn(name: 'student_id', nullable: false, onDelete: 'CASCADE')]
    private Student $student;

    #[ORM\ManyToOne(targetEntity: SchoolLine::class)]
    #[ORM\JoinColumn(name: 'school_line_id', nullable: false)]
    private SchoolLine $schoolLine;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'organization_id', nullable: false)]
    private Organization $organization;

    #[ORM\Column(name: 'service_date', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $serviceDate;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $leg;

    #[ORM\Column(name: 'event_type', type: Types::STRING, length: 16)]
    private string $eventType;

    #[ORM\Column(name: 'occurred_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $occurredAt;

    #[ORM\Column(name: 'synced_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $syncedAt;

    #[ORM\Column(name: 'source_event_id', type: Types::STRING, length: 120, nullable: true)]
    private ?string $sourceEventId;

    public function __construct(
        Student $student,
        SchoolLine $schoolLine,
        Organization $organization,
        \DateTimeImmutable $serviceDate,
        string $leg,
        string $eventType,
        \DateTimeImmutable $occurredAt,
        ?\DateTimeImmutable $syncedAt = null,
        ?string $sourceEventId = null,
    ) {
        $leg = mb_strtolower(trim($leg));
        if (!in_array($leg, [self::LEG_OUTBOUND, self::LEG_RETURN], true)) {
            throw new \DomainException('Trecho de embarque invalido (use outbound ou return).');
        }

        $eventType = mb_strtolower(trim($eventType));
        if (!in_array($eventType, [self::TYPE_BOARDED, self::TYPE_ALIGHTED], true)) {
            throw new \DomainException('Tipo de evento de embarque invalido (use boarded ou alighted).');
        }

        $this->student = $student;
        $this->schoolLine = $schoolLine;
        $this->organization = $organization;
        $this->serviceDate = $serviceDate;
        $this->leg = $leg;
        $this->eventType = $eventType;
        $this->occurredAt = $occurredAt;
        $this->syncedAt = $syncedAt ?? new \DateTimeImmutable();
        $this->sourceEventId = null !== $sourceEventId && '' !== trim($sourceEventId) ? mb_substr(trim($sourceEventId), 0, 120) : null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStudent(): Student
    {
        return $this->student;
    }

    public function getSchoolLine(): SchoolLine
    {
        return $this->schoolLine;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getServiceDate(): \DateTimeImmutable
    {
        return $this->serviceDate;
    }

    public function getLeg(): string
    {
        return $this->leg;
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getSyncedAt(): \DateTimeImmutable
    {
        return $this->syncedAt;
    }

    public function getSourceEventId(): ?string
    {
        return $this->sourceEventId;
    }

    public function isDelayedSync(): bool
    {
        return $this->syncedAt->getTimestamp() - $this->occurredAt->getTimestamp() > 60;
    }
}
