<?php

namespace App\Entity\Education;

use App\Entity\Organization\Organization;
use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'education_student_portal_grant')]
#[ORM\Index(name: 'idx_edu_spg_user', columns: ['user_id'])]
#[ORM\Index(name: 'idx_edu_spg_student', columns: ['student_id'])]
#[ORM\Index(name: 'idx_edu_spg_org', columns: ['organization_id'])]
#[ORM\Index(name: 'idx_edu_spg_granted_by', columns: ['granted_by_id'])]
#[ORM\Index(name: 'idx_edu_spg_revoked_by', columns: ['revoked_by_id'])]
class StudentPortalGrant
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false)]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Student::class)]
    #[ORM\JoinColumn(name: 'student_id', nullable: false, onDelete: 'CASCADE')]
    private Student $student;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'organization_id', nullable: false)]
    private Organization $organization;

    #[ORM\Column(name: 'can_consult', type: Types::BOOLEAN)]
    private bool $canConsult;

    #[ORM\Column(name: 'can_act', type: Types::BOOLEAN)]
    private bool $canAct;

    #[ORM\Column(name: 'valid_from', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $validFrom;

    #[ORM\Column(name: 'valid_until', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validUntil;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'granted_by_id', nullable: false)]
    private User $grantedBy;

    #[ORM\Column(name: 'revoked_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'revoked_by_id', nullable: true)]
    private ?User $revokedBy = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        User $user,
        Student $student,
        Organization $organization,
        bool $canConsult,
        bool $canAct,
        User $grantedBy,
        ?\DateTimeImmutable $validFrom = null,
        ?\DateTimeImmutable $validUntil = null,
        ?\DateTimeImmutable $createdAt = null,
    ) {
        $now = $createdAt ?? new \DateTimeImmutable();
        $validFrom ??= $now;
        if (null !== $validUntil && $validUntil <= $validFrom) {
            throw new \DomainException('Vigencia do vinculo escolar invalida.');
        }

        $this->user = $user;
        $this->student = $student;
        $this->organization = $organization;
        $this->canConsult = $canConsult;
        $this->canAct = $canAct;
        $this->grantedBy = $grantedBy;
        $this->validFrom = $validFrom;
        $this->validUntil = $validUntil;
        $this->createdAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getStudent(): Student
    {
        return $this->student;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function canConsult(): bool
    {
        return $this->canConsult;
    }

    public function canAct(): bool
    {
        return $this->canAct;
    }

    public function revoke(User $actor, ?\DateTimeImmutable $at = null): void
    {
        $this->revokedAt = $at ?? new \DateTimeImmutable();
        $this->revokedBy = $actor;
    }

    public function isActiveAt(\DateTimeImmutable $at): bool
    {
        return $this->validFrom <= $at
            && (null === $this->validUntil || $this->validUntil > $at)
            && (null === $this->revokedAt || $this->revokedAt > $at);
    }
}
