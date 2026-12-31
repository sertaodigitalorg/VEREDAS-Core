<?php

namespace App\Entity\Education;

use App\Entity\Organization\Organization;
use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Operational notice that a student will not use school transport on a given date/leg.
 * Does NOT alter school attendance records and does NOT override actual boarding events.
 */
#[ORM\Entity]
#[ORM\Table(name: 'education_student_transport_absence_notice')]
#[ORM\Index(name: 'idx_edu_abs_student', columns: ['student_id'])]
#[ORM\Index(name: 'idx_edu_abs_line', columns: ['school_line_id'])]
#[ORM\Index(name: 'idx_edu_abs_org', columns: ['organization_id'])]
#[ORM\Index(name: 'idx_edu_abs_reported_by', columns: ['reported_by_id'])]
#[ORM\Index(name: 'idx_edu_abs_lookup', columns: ['school_line_id', 'service_date', 'leg', 'status'])]
class StudentTransportAbsenceNotice
{
    final public const LEG_OUTBOUND = 'outbound';
    final public const LEG_RETURN = 'return';
    final public const LEG_BOTH = 'both';

    final public const STATUS_ACTIVE = 'active';
    final public const STATUS_CANCELLED = 'cancelled';
    final public const STATUS_RECONCILED_WITH_BOARDING = 'reconciled_with_boarding';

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

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'reported_by_id', nullable: false)]
    private User $reportedBy;

    #[ORM\Column(name: 'service_date', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $serviceDate;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $leg;

    #[ORM\Column(type: Types::STRING, length: 32)]
    private string $status = self::STATUS_ACTIVE;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $reason = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'cancelled_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    public function __construct(
        Student $student,
        SchoolLine $schoolLine,
        Organization $organization,
        User $reportedBy,
        \DateTimeImmutable $serviceDate,
        string $leg,
        ?string $reason = null,
        ?\DateTimeImmutable $now = null,
    ) {
        $leg = mb_strtolower(trim($leg));
        if (!in_array($leg, [self::LEG_OUTBOUND, self::LEG_RETURN, self::LEG_BOTH], true)) {
            throw new \DomainException('Trecho invalido (use outbound, return ou both).');
        }

        $now ??= new \DateTimeImmutable();
        $this->student = $student;
        $this->schoolLine = $schoolLine;
        $this->organization = $organization;
        $this->reportedBy = $reportedBy;
        $this->serviceDate = $serviceDate;
        $this->leg = $leg;
        $this->reason = null !== $reason && '' !== trim($reason) ? mb_substr(trim($reason), 0, 255) : null;
        $this->createdAt = $now;
        $this->updatedAt = $now;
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

    public function getReportedBy(): User
    {
        return $this->reportedBy;
    }

    public function getServiceDate(): \DateTimeImmutable
    {
        return $this->serviceDate;
    }

    public function getLeg(): string
    {
        return $this->leg;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function coversLeg(string $boardingLeg): bool
    {
        return self::LEG_BOTH === $this->leg || $this->leg === $boardingLeg;
    }

    public function markReconciledWithBoarding(?\DateTimeImmutable $at = null): void
    {
        if (self::STATUS_CANCELLED === $this->status) {
            return;
        }
        $this->status = self::STATUS_RECONCILED_WITH_BOARDING;
        $this->updatedAt = $at ?? new \DateTimeImmutable();
    }

    public function cancel(?\DateTimeImmutable $at = null): void
    {
        if (self::STATUS_ACTIVE !== $this->status) {
            throw new \DomainException('Somente avisos ativos podem ser cancelados.');
        }
        $now = $at ?? new \DateTimeImmutable();
        $this->status = self::STATUS_CANCELLED;
        $this->cancelledAt = $now;
        $this->updatedAt = $now;
    }
}
