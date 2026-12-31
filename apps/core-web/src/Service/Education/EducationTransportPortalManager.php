<?php

namespace App\Service\Education;

use App\Entity\Education\SchoolLine;
use App\Entity\Education\Student;
use App\Entity\Education\StudentBoardingEvent;
use App\Entity\Education\StudentPortalGrant;
use App\Entity\Education\StudentTransportAbsenceNotice;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Repository\AuthorizationGrantRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Manages Portal Educacao student boarding tracking, idempotent absence notices
 * (outbound, return, both), delayed-sync reconciliation, and strict RBAC isolation.
 */
final class EducationTransportPortalManager
{
    public const GRANT_ACTION_MANAGE = 'manage';
    public const GRANT_MODULE_EDUCATION = 'education';
    public const GRANT_RESOURCE_SCHOOL_TRANSPORT = 'school_transport';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuthorizationGrantRepository $grants,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function consultStudentTransport(
        User $guardian,
        Student $student,
        \DateTimeImmutable $serviceDate,
        ?string $leg = null,
        ?\DateTimeImmutable $at = null,
    ): array {
        $at ??= new \DateTimeImmutable();
        $grant = $this->assertGuardianGrant($guardian, $student, false, $at);

        $eventCriteria = [
            'student' => $student,
            'serviceDate' => $serviceDate,
        ];
        if (null !== $leg && '' !== trim($leg)) {
            $normalizedLeg = mb_strtolower(trim($leg));
            if (!in_array($normalizedLeg, [StudentBoardingEvent::LEG_OUTBOUND, StudentBoardingEvent::LEG_RETURN], true)) {
                throw new \DomainException('Trecho de consulta invalido (use outbound ou return).');
            }
            $eventCriteria['leg'] = $normalizedLeg;
        }

        $events = $this->entityManager->getRepository(StudentBoardingEvent::class)->findBy(
            $eventCriteria,
            ['occurredAt' => 'ASC', 'id' => 'ASC'],
        );

        $notices = $this->entityManager->getRepository(StudentTransportAbsenceNotice::class)->findBy(
            ['student' => $student, 'serviceDate' => $serviceDate],
            ['id' => 'ASC'],
        );

        return [
            'studentId' => $student->getId(),
            'date' => $serviceDate->format('Y-m-d'),
            'canConsult' => $grant->canConsult(),
            'canAct' => $grant->canAct(),
            'updateStatus' => [] === $events ? 'pending_update' : 'available',
            'events' => array_map(static fn (StudentBoardingEvent $e): array => [
                'id' => $e->getId(),
                'schoolLineId' => $e->getSchoolLine()->getId(),
                'leg' => $e->getLeg(),
                'eventType' => $e->getEventType(),
                'occurredAt' => $e->getOccurredAt()->format(\DateTimeInterface::ATOM),
                'syncedAt' => $e->getSyncedAt()->format(\DateTimeInterface::ATOM),
                'delayedSync' => $e->isDelayedSync(),
            ], $events),
            'absenceNotices' => array_map(static fn (StudentTransportAbsenceNotice $n): array => [
                'id' => $n->getId(),
                'schoolLineId' => $n->getSchoolLine()->getId(),
                'leg' => $n->getLeg(),
                'status' => $n->getStatus(),
                'reason' => $n->getReason(),
            ], $notices),
        ];
    }

    /**
     * Registers an absence notice idempotently. Never alters school attendance
     * and never overwrites or removes actual boarding events.
     *
     * @return array{notice: StudentTransportAbsenceNotice, duplicate: bool}
     */
    public function reportAbsence(
        User $guardian,
        Student $student,
        SchoolLine $schoolLine,
        \DateTimeImmutable $serviceDate,
        string $leg,
        ?string $reason = null,
        ?\DateTimeImmutable $at = null,
    ): array {
        $at ??= new \DateTimeImmutable();
        $grant = $this->assertGuardianGrant($guardian, $student, true, $at);

        $normalizedLeg = mb_strtolower(trim($leg));
        if (!in_array($normalizedLeg, [
            StudentTransportAbsenceNotice::LEG_OUTBOUND,
            StudentTransportAbsenceNotice::LEG_RETURN,
            StudentTransportAbsenceNotice::LEG_BOTH,
        ], true)) {
            throw new \DomainException('Trecho invalido (use outbound, return ou both).');
        }

        // Idempotency: repeating the same request returns the existing active/reconciled notice
        $existingNotices = $this->entityManager->getRepository(StudentTransportAbsenceNotice::class)->findBy([
            'student' => $student,
            'schoolLine' => $schoolLine,
            'serviceDate' => $serviceDate,
            'leg' => $normalizedLeg,
        ], ['id' => 'DESC']);

        foreach ($existingNotices as $existing) {
            if (StudentTransportAbsenceNotice::STATUS_CANCELLED !== $existing->getStatus()) {
                return ['notice' => $existing, 'duplicate' => true];
            }
        }

        $notice = new StudentTransportAbsenceNotice(
            $student,
            $schoolLine,
            $grant->getOrganization(),
            $guardian,
            $serviceDate,
            $normalizedLeg,
            $reason,
            $at,
        );

        // If an actual boarding event already exists for a covered leg, keep the boarding event intact
        // and mark the notice as reconciled_with_boarding.
        $existingEvents = $this->entityManager->getRepository(StudentBoardingEvent::class)->findBy([
            'student' => $student,
            'serviceDate' => $serviceDate,
        ]);
        foreach ($existingEvents as $event) {
            if ($notice->coversLeg($event->getLeg())) {
                $notice->markReconciledWithBoarding($at);
                break;
            }
        }

        $this->entityManager->persist($notice);
        $this->entityManager->flush();

        return ['notice' => $notice, 'duplicate' => false];
    }

    public function cancelAbsence(
        User $guardian,
        Student $student,
        StudentTransportAbsenceNotice $notice,
        ?\DateTimeImmutable $at = null,
    ): StudentTransportAbsenceNotice {
        $at ??= new \DateTimeImmutable();
        $this->assertGuardianGrant($guardian, $student, true, $at);

        if ($notice->getStudent()->getId() !== $student->getId()) {
            throw new AccessDeniedException('Aviso nao pertence ao aluno informado.');
        }

        $notice->cancel($at);
        $this->entityManager->flush();

        return $notice;
    }

    /**
     * Records a boarding/alighting event (including delayed offline sync) and
     * reconciles any active absence notice covering the same leg without erasing either record.
     *
     * @return array{event: StudentBoardingEvent, duplicate: bool, reconciledNotices: int}
     */
    public function recordBoardingEvent(
        User $staffActor,
        Organization $organization,
        Student $student,
        SchoolLine $schoolLine,
        \DateTimeImmutable $serviceDate,
        string $leg,
        string $eventType,
        \DateTimeImmutable $occurredAt,
        ?\DateTimeImmutable $syncedAt = null,
        ?string $sourceEventId = null,
    ): array {
        $syncedAt ??= new \DateTimeImmutable();
        $this->assertStaffCanManage($staffActor, $organization, $syncedAt);

        if (null !== $sourceEventId && '' !== trim($sourceEventId)) {
            $existing = $this->entityManager->getRepository(StudentBoardingEvent::class)->findOneBy([
                'sourceEventId' => trim($sourceEventId),
            ]);
            if ($existing instanceof StudentBoardingEvent) {
                return ['event' => $existing, 'duplicate' => true, 'reconciledNotices' => 0];
            }
        }

        $event = new StudentBoardingEvent(
            $student,
            $schoolLine,
            $organization,
            $serviceDate,
            $leg,
            $eventType,
            $occurredAt,
            $syncedAt,
            $sourceEventId,
        );
        $this->entityManager->persist($event);

        $activeNotices = $this->entityManager->getRepository(StudentTransportAbsenceNotice::class)->findBy([
            'student' => $student,
            'serviceDate' => $serviceDate,
            'status' => StudentTransportAbsenceNotice::STATUS_ACTIVE,
        ]);

        $reconciled = 0;
        foreach ($activeNotices as $notice) {
            if ($notice->coversLeg($event->getLeg())) {
                $notice->markReconciledWithBoarding($syncedAt);
                ++$reconciled;
            }
        }

        $this->entityManager->flush();

        return ['event' => $event, 'duplicate' => false, 'reconciledNotices' => $reconciled];
    }

    /**
     * @return list<StudentTransportAbsenceNotice>
     */
    public function listAbsenceNoticesForStaff(
        User $staffActor,
        Organization $organization,
        SchoolLine $schoolLine,
        \DateTimeImmutable $serviceDate,
        ?string $leg = null,
        ?\DateTimeImmutable $at = null,
    ): array {
        $at ??= new \DateTimeImmutable();
        $this->assertStaffCanManage($staffActor, $organization, $at);

        $criteria = [
            'organization' => $organization,
            'schoolLine' => $schoolLine,
            'serviceDate' => $serviceDate,
        ];
        if (null !== $leg && '' !== trim($leg)) {
            $criteria['leg'] = mb_strtolower(trim($leg));
        }

        return $this->entityManager->getRepository(StudentTransportAbsenceNotice::class)->findBy(
            $criteria,
            ['id' => 'ASC'],
        );
    }

    private function assertGuardianGrant(
        User $guardian,
        Student $student,
        bool $requireAct,
        \DateTimeImmutable $at,
    ): StudentPortalGrant {
        $grants = $this->entityManager->getRepository(StudentPortalGrant::class)->findBy(
            ['user' => $guardian, 'student' => $student],
            ['id' => 'DESC'],
        );

        foreach ($grants as $grant) {
            if (!$grant->isActiveAt($at)) {
                continue;
            }
            if ($requireAct) {
                if (!$grant->canAct()) {
                    throw new AccessDeniedException('Vinculo apenas de consulta nao autoriza registrar aviso de ausencia.');
                }

                return $grant;
            }
            if ($grant->canConsult()) {
                return $grant;
            }
        }

        throw new AccessDeniedException('Conta sem vinculo escolar ativo autorizado para este aluno.');
    }

    public function assertStaffCanManage(User $actor, Organization $organization, \DateTimeImmutable $at): void
    {
        if (in_array(User::ROLE_ADMIN, $actor->getRoles(), true)) {
            return;
        }

        $hasGrant = $this->grants->hasActiveExactGrant(
            $actor,
            $organization,
            self::GRANT_ACTION_MANAGE,
            self::GRANT_MODULE_EDUCATION,
            self::GRANT_RESOURCE_SCHOOL_TRANSPORT,
            $at,
        );

        if (!$hasGrant) {
            throw new AccessDeniedException('Operacao exige autorizacao setorial ativa no modulo Educacao para este orgao.');
        }
    }
}
