<?php

namespace App\Api\Controller;

use App\Entity\Education\SchoolLine;
use App\Entity\Education\Student;
use App\Entity\Education\StudentTransportAbsenceNotice;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Service\Education\EducationTransportPortalManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Portal Educacao endpoints for student boarding tracking and absence notices.
 */
final class EducationTransportPortalController extends AbstractController
{
    #[Route('/api/v1/education/portal/students/{studentId}/transport', name: 'api_edu_portal_student_transport', requirements: ['studentId' => Requirement::POSITIVE_INT], methods: ['GET'])]
    public function studentTransport(
        int $studentId,
        Request $request,
        #[CurrentUser] ?User $user,
        EducationTransportPortalManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $student = $entityManager->find(Student::class, $studentId);
        if (!$student instanceof Student) {
            throw $this->createAccessDeniedException('Aluno nao autorizado.');
        }

        $dateStr = trim($request->query->getString('date'));
        try {
            $serviceDate = '' !== $dateStr
                ? new \DateTimeImmutable($dateStr)
                : new \DateTimeImmutable('today');
        } catch (\Exception) {
            return new JsonResponse(['error' => 'Data invalida (use YYYY-MM-DD).'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $payload = $manager->consultStudentTransport(
                $user,
                $student,
                $serviceDate,
                $request->query->getString('leg') ?: null,
            );
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse($payload, Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/v1/education/portal/students/{studentId}/absence-notices', name: 'api_edu_portal_absence_create', requirements: ['studentId' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function createAbsenceNotice(
        int $studentId,
        Request $request,
        #[CurrentUser] ?User $user,
        EducationTransportPortalManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $student = $entityManager->find(Student::class, $studentId);
        if (!$student instanceof Student) {
            throw $this->createAccessDeniedException('Aluno nao autorizado.');
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return new JsonResponse(['error' => 'Payload JSON invalido.'], Response::HTTP_BAD_REQUEST);
        }

        // Reject attempts to tamper studentId in payload vs URL
        if (isset($payload['studentId']) && (int) $payload['studentId'] !== $studentId) {
            throw $this->createAccessDeniedException('Divergencia de identificador do aluno.');
        }

        $line = $entityManager->find(SchoolLine::class, (int) ($payload['schoolLineId'] ?? 0));
        if (!$line instanceof SchoolLine) {
            return new JsonResponse(['error' => 'Linha escolar obrigatoria.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $serviceDate = new \DateTimeImmutable((string) ($payload['date'] ?? ''));
        } catch (\Exception) {
            return new JsonResponse(['error' => 'Data obrigatoria no formato YYYY-MM-DD.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $result = $manager->reportAbsence(
                $user,
                $student,
                $line,
                $serviceDate,
                (string) ($payload['leg'] ?? ''),
                isset($payload['reason']) ? (string) $payload['reason'] : null,
            );
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $notice = $result['notice'];

        return new JsonResponse([
            'id' => $notice->getId(),
            'studentId' => $student->getId(),
            'schoolLineId' => $line->getId(),
            'date' => $notice->getServiceDate()->format('Y-m-d'),
            'leg' => $notice->getLeg(),
            'status' => $notice->getStatus(),
            'duplicate' => $result['duplicate'],
        ], $result['duplicate'] ? Response::HTTP_OK : Response::HTTP_CREATED, ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/v1/education/portal/students/{studentId}/absence-notices/{noticeId}/cancel', name: 'api_edu_portal_absence_cancel', requirements: ['studentId' => Requirement::POSITIVE_INT, 'noticeId' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function cancelAbsenceNotice(
        int $studentId,
        int $noticeId,
        #[CurrentUser] ?User $user,
        EducationTransportPortalManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $student = $entityManager->find(Student::class, $studentId);
        $notice = $entityManager->find(StudentTransportAbsenceNotice::class, $noticeId);
        if (!$student instanceof Student || !$notice instanceof StudentTransportAbsenceNotice) {
            throw $this->createAccessDeniedException('Aviso ou aluno nao autorizado.');
        }

        try {
            $manager->cancelAbsence($user, $student, $notice);
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse(['id' => $notice->getId(), 'status' => $notice->getStatus()], Response::HTTP_OK);
    }

    #[Route('/api/v1/education/staff/boarding-events', name: 'api_edu_staff_boarding_create', methods: ['POST'])]
    public function recordBoardingEvent(
        Request $request,
        #[CurrentUser] ?User $user,
        EducationTransportPortalManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return new JsonResponse(['error' => 'Payload JSON invalido.'], Response::HTTP_BAD_REQUEST);
        }

        $org = $entityManager->find(Organization::class, (int) ($payload['organizationId'] ?? 0));
        $student = $entityManager->find(Student::class, (int) ($payload['studentId'] ?? 0));
        $line = $entityManager->find(SchoolLine::class, (int) ($payload['schoolLineId'] ?? 0));
        if (!$org instanceof Organization || !$student instanceof Student || !$line instanceof SchoolLine) {
            return new JsonResponse(['error' => 'Orgao, aluno e linha escolar sao obrigatorios.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $serviceDate = new \DateTimeImmutable((string) ($payload['date'] ?? ''));
            $occurredAt = new \DateTimeImmutable((string) ($payload['occurredAt'] ?? 'now'));
            $syncedAt = isset($payload['syncedAt']) ? new \DateTimeImmutable((string) $payload['syncedAt']) : null;
        } catch (\Exception) {
            return new JsonResponse(['error' => 'Datas/horarios invalidos.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $result = $manager->recordBoardingEvent(
                $user,
                $org,
                $student,
                $line,
                $serviceDate,
                (string) ($payload['leg'] ?? ''),
                (string) ($payload['eventType'] ?? ''),
                $occurredAt,
                $syncedAt,
                isset($payload['sourceEventId']) ? (string) $payload['sourceEventId'] : null,
            );
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $event = $result['event'];

        return new JsonResponse([
            'id' => $event->getId(),
            'duplicate' => $result['duplicate'],
            'delayedSync' => $event->isDelayedSync(),
            'reconciledNotices' => $result['reconciledNotices'],
        ], $result['duplicate'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    #[Route('/api/v1/education/staff/absence-notices', name: 'api_edu_staff_absence_list', methods: ['GET'])]
    public function staffAbsenceNotices(
        Request $request,
        #[CurrentUser] ?User $user,
        EducationTransportPortalManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $org = $entityManager->find(Organization::class, $request->query->getInt('organizationId'));
        $line = $entityManager->find(SchoolLine::class, $request->query->getInt('schoolLineId'));
        if (!$org instanceof Organization || !$line instanceof SchoolLine) {
            return new JsonResponse(['error' => 'Orgao e linha escolar sao obrigatorios.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $serviceDate = new \DateTimeImmutable($request->query->getString('date') ?: 'today');
        } catch (\Exception) {
            return new JsonResponse(['error' => 'Data invalida.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $notices = $manager->listAbsenceNoticesForStaff(
            $user,
            $org,
            $line,
            $serviceDate,
            $request->query->getString('leg') ?: null,
        );

        return new JsonResponse([
            'organizationId' => $org->getId(),
            'schoolLineId' => $line->getId(),
            'date' => $serviceDate->format('Y-m-d'),
            'items' => array_map(static fn (StudentTransportAbsenceNotice $n): array => [
                'id' => $n->getId(),
                'studentId' => $n->getStudent()->getId(),
                'leg' => $n->getLeg(),
                'status' => $n->getStatus(),
                'reason' => $n->getReason(),
            ], $notices),
        ], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }
}
