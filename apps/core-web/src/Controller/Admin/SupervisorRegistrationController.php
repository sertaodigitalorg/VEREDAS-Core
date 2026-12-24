<?php

namespace App\Controller\Admin;

use App\Entity\Operations\Supervisor;
use App\Entity\Operations\SupervisorRegistrationRequest;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/supervisor-registrations')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class SupervisorRegistrationController extends AbstractController
{
    private function assertManagerOrAdmin(): void
    {
        if (!$this->isGranted(User::ROLE_ADMIN) && !$this->isGranted(User::ROLE_MANAGER)) {
            throw $this->createAccessDeniedException('Acesso restrito a administradores e gestores.');
        }
    }

    #[Route('/gestor', name: 'admin_manager_portal', defaults: ['managerRequest' => true], methods: ['GET'])]
    #[Route('', name: 'admin_supervisor_registration_index', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $entityManager, bool $managerRequest = false): Response
    {
        $this->assertManagerOrAdmin();
        $allowedStatuses = [
            SupervisorRegistrationRequest::STATUS_PENDING,
            SupervisorRegistrationRequest::STATUS_APPROVED,
            SupervisorRegistrationRequest::STATUS_REJECTED,
            'all',
        ];
        $statusFilter = (string) $request->query->get('status', SupervisorRegistrationRequest::STATUS_PENDING);
        if (!\in_array($statusFilter, $allowedStatuses, true)) {
            $statusFilter = SupervisorRegistrationRequest::STATUS_PENDING;
        }

        $criteria = ['managerRequest' => $managerRequest];
        if ('all' !== $statusFilter) {
            $criteria['status'] = $statusFilter;
        }

        $repo = $entityManager->getRepository(SupervisorRegistrationRequest::class);
        $requests = $repo->findBy($criteria, ['createdAt' => 'DESC']);
        $totalAll = $repo->count(['managerRequest' => $managerRequest]);

        return $this->render('admin/supervisor_registration/index.html.twig', [
            'requests' => $requests,
            'managerRequest' => $managerRequest,
            'statusFilter' => $statusFilter,
            'totalAll' => $totalAll,
        ]);
    }

    #[Route('/gestor/{id}/edit', name: 'admin_manager_registration_edit', requirements: ['id' => Requirement::POSITIVE_INT], defaults: ['managerRequest' => true], methods: ['GET', 'POST'])]
    #[Route('/{id}/edit', name: 'admin_supervisor_registration_edit', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        EntityManagerInterface $entityManager,
        #[CurrentUser] User $admin,
        int $id,
        bool $managerRequest = false,
    ): Response {
        $this->assertManagerOrAdmin();
        $indexRoute = $managerRequest ? 'admin_manager_portal' : 'admin_supervisor_registration_index';
        $registration = $entityManager->find(SupervisorRegistrationRequest::class, $id);
        if (!$registration instanceof SupervisorRegistrationRequest || $managerRequest !== $registration->isManagerRequest()) {
            throw $this->createNotFoundException('Solicitacao nao encontrada.');
        }

        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('edit_registration_'.$id, (string) $request->request->get('token', ''))) {
                $this->addFlash('danger', 'Token de seguranca invalido.');

                return $this->redirectToRoute($indexRoute);
            }

            $fullName = trim((string) $request->request->get('fullName', ''));
            $jobTitle = trim((string) $request->request->get('jobTitle', ''));
            $cpf = preg_replace('/\D+/', '', (string) $request->request->get('cpf', '')) ?? '';
            $phone = trim((string) $request->request->get('phone', ''));
            $username = mb_strtolower(trim((string) $request->request->get('username', '')));
            $email = mb_strtolower(trim((string) $request->request->get('email', '')));
            $status = (string) $request->request->get('status', $registration->getStatus());

            if (mb_strlen($fullName) < 3) {
                $errors[] = 'Informe um nome completo valido (minimo 3 caracteres).';
            }
            if (11 !== \strlen($cpf)) {
                $errors[] = 'Informe um CPF valido com 11 digitos.';
            }
            if ('' === $phone) {
                $errors[] = 'Informe o telefone.';
            }
            if (mb_strlen($username) < 3) {
                $errors[] = 'Informe um nome de usuario valido (minimo 3 caracteres).';
            }
            if (false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Informe um e-mail valido.';
            }
            if (!\in_array($status, [
                SupervisorRegistrationRequest::STATUS_PENDING,
                SupervisorRegistrationRequest::STATUS_APPROVED,
                SupervisorRegistrationRequest::STATUS_REJECTED,
            ], true)) {
                $errors[] = 'Status invalido.';
            }

            if ([] === $errors) {
                $registration->setFullName($fullName);
                if ($managerRequest) {
                    $registration->setJobTitle($jobTitle);
                }
                $registration->setCpf($cpf);
                $registration->setPhone($phone);
                $registration->setUsername($username);
                $registration->setEmail($email);
                if ($status !== $registration->getStatus()) {
                    $registration->review($status, $admin);
                }
                $registration->touch();
                $entityManager->flush();

                $this->addFlash('success', 'Solicitacao atualizada com sucesso.');

                return $this->redirectToRoute($indexRoute, ['status' => 'all'], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('admin/supervisor_registration/edit.html.twig', [
            'registration' => $registration,
            'managerRequest' => $managerRequest,
            'errors' => $errors,
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/gestor/{id}/delete', name: 'admin_manager_registration_delete', requirements: ['id' => Requirement::POSITIVE_INT], defaults: ['managerRequest' => true], methods: ['POST'])]
    #[Route('/{id}/delete', name: 'admin_supervisor_registration_delete', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function delete(
        Request $request,
        EntityManagerInterface $entityManager,
        int $id,
        bool $managerRequest = false,
    ): Response {
        $this->assertManagerOrAdmin();
        $indexRoute = $managerRequest ? 'admin_manager_portal' : 'admin_supervisor_registration_index';
        if (!$this->isCsrfTokenValid('delete_registration_'.$id, (string) $request->request->get('token', ''))) {
            $this->addFlash('danger', 'Nao foi possivel validar a exclusao.');

            return $this->redirectToRoute($indexRoute);
        }

        $registration = $entityManager->find(SupervisorRegistrationRequest::class, $id);
        if ($registration instanceof SupervisorRegistrationRequest && $managerRequest === $registration->isManagerRequest()) {
            $entityManager->remove($registration);
            $entityManager->flush();
            $this->addFlash('success', 'Solicitacao removida com sucesso.');
        }

        return $this->redirectToRoute($indexRoute, ['status' => (string) $request->request->get('statusFilter', 'pending')], Response::HTTP_SEE_OTHER);
    }

    #[Route('/gestor/clear', name: 'admin_manager_registration_clear', defaults: ['managerRequest' => true], methods: ['POST'])]
    #[Route('/clear', name: 'admin_supervisor_registration_clear', methods: ['POST'])]
    public function clear(
        Request $request,
        EntityManagerInterface $entityManager,
        bool $managerRequest = false,
    ): Response {
        $this->assertManagerOrAdmin();
        $indexRoute = $managerRequest ? 'admin_manager_portal' : 'admin_supervisor_registration_index';
        $tokenId = $managerRequest ? 'clear_manager_registrations' : 'clear_supervisor_registrations';
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('token', ''))) {
            $this->addFlash('danger', 'Nao foi possivel validar a remocao em lote.');

            return $this->redirectToRoute($indexRoute);
        }

        $removed = $entityManager->createQueryBuilder()
            ->delete(SupervisorRegistrationRequest::class, 'r')
            ->where('r.managerRequest = :managerRequest')
            ->setParameter('managerRequest', $managerRequest)
            ->getQuery()
            ->execute();

        $this->addFlash('success', sprintf('%d solicitacao(oes) removida(s).', (int) $removed));

        return $this->redirectToRoute($indexRoute, [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/gestor/{id}/approve', name: 'admin_manager_registration_approve', requirements: ['id' => Requirement::POSITIVE_INT], defaults: ['managerRequest' => true], methods: ['POST'])]
    #[Route('/{id}/approve', name: 'admin_supervisor_registration_approve', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function approve(
        Request $request,
        EntityManagerInterface $entityManager,
        UserRepository $users,
        #[CurrentUser] User $admin,
        int $id,
        bool $managerRequest = false,
    ): Response {
        $this->assertManagerOrAdmin();
        $indexRoute = $managerRequest ? 'admin_manager_portal' : 'admin_supervisor_registration_index';

        return $entityManager->wrapInTransaction(function () use ($request, $entityManager, $admin, $id, $managerRequest, $indexRoute, $users): Response {
            $registration = $entityManager->find(SupervisorRegistrationRequest::class, $id, LockMode::PESSIMISTIC_WRITE);
            if (!$registration instanceof SupervisorRegistrationRequest
                || $managerRequest !== $registration->isManagerRequest()
                || SupervisorRegistrationRequest::STATUS_PENDING !== $registration->getStatus()
            ) {
                $this->addFlash('warning', 'Essa solicitacao nao esta mais pendente.');

                return $this->redirectToRoute($indexRoute);
            }

            if (!$this->isCsrfTokenValid('approve_supervisor_'.$id, $request->getPayload()->get('token'))) {
                $this->addFlash('danger', 'Nao foi possivel validar a aprovacao.');

                return $this->redirectToRoute($indexRoute);
            }

            if (null !== $users->findOneBy(['username' => $registration->getUsername()])
                || null !== $users->findOneBy(['email' => $registration->getEmail()])
                || null !== $entityManager->getRepository(Supervisor::class)->findOneBy(['cpf' => $registration->getCpf()])
            ) {
                $this->addFlash('danger', 'Ja existe uma conta ou cadastro com os dados informados. Ajuste o cadastro antes de aprovar.');

                return $this->redirectToRoute($indexRoute);
            }

            $passwordHash = $registration->getPasswordHash();
            if (null === $passwordHash) {
                $this->addFlash('danger', 'A solicitacao nao possui uma credencial valida e nao pode ser aprovada.');

                return $this->redirectToRoute($indexRoute);
            }

            $supervisor = new User();
            $supervisor->setFullName($registration->getFullName());
            $supervisor->setUsername($registration->getUsername());
            $supervisor->setEmail($registration->getEmail());
            $supervisor->setPassword($passwordHash);
            $supervisor->setRoles([$managerRequest ? User::ROLE_MANAGER : User::ROLE_SUPERVISOR]);

            $supervisorRecord = new Supervisor();
            $supervisorRecord->setUser($supervisor);
            $supervisorRecord->setFullName($registration->getFullName());
            $supervisorRecord->setCpf($registration->getCpf());
            $supervisorRecord->setPhone($registration->getPhone());
            if ($managerRequest && null !== $registration->getJobTitle()) {
                $supervisorRecord->setQualification($registration->getJobTitle());
            }

            $registration->review(SupervisorRegistrationRequest::STATUS_APPROVED, $admin);
            $entityManager->persist($supervisor);
            $entityManager->persist($supervisorRecord);

            if ($managerRequest) {
                $this->addFlash('success', 'Gestor aprovado. O acesso ao Portal do Gestor foi liberado.');

                return $this->redirectToRoute('admin_operations_registry', ['slug' => 'gestores'], Response::HTTP_SEE_OTHER);
            }

            $this->addFlash('success', 'Supervisor aprovado. Ele ja pode entrar na PWA Supervisor.');

            return $this->redirectToRoute('admin_operations_registry', ['slug' => 'monitores'], Response::HTTP_SEE_OTHER);
        });
    }

    #[Route('/gestor/{id}/reject', name: 'admin_manager_registration_reject', requirements: ['id' => Requirement::POSITIVE_INT], defaults: ['managerRequest' => true], methods: ['POST'])]
    #[Route('/{id}/reject', name: 'admin_supervisor_registration_reject', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function reject(
        Request $request,
        EntityManagerInterface $entityManager,
        #[CurrentUser] User $admin,
        int $id,
        bool $managerRequest = false,
    ): Response {
        $this->assertManagerOrAdmin();
        $indexRoute = $managerRequest ? 'admin_manager_portal' : 'admin_supervisor_registration_index';

        return $entityManager->wrapInTransaction(function () use ($request, $entityManager, $admin, $id, $managerRequest, $indexRoute): Response {
            $registration = $entityManager->find(SupervisorRegistrationRequest::class, $id, LockMode::PESSIMISTIC_WRITE);
            if (!$registration instanceof SupervisorRegistrationRequest
                || $managerRequest !== $registration->isManagerRequest()
                || SupervisorRegistrationRequest::STATUS_PENDING !== $registration->getStatus()
            ) {
                $this->addFlash('warning', 'Essa solicitacao nao esta mais pendente.');

                return $this->redirectToRoute($indexRoute);
            }

            if (!$this->isCsrfTokenValid('reject_supervisor_'.$id, $request->getPayload()->get('token'))) {
                $this->addFlash('danger', 'Nao foi possivel validar a rejeicao.');

                return $this->redirectToRoute($indexRoute);
            }

            $registration->review(SupervisorRegistrationRequest::STATUS_REJECTED, $admin);

            $this->addFlash('success', $managerRequest ? 'Solicitação de gestor recusada.' : 'Solicitacao de supervisor recusada.');

            return $this->redirectToRoute($indexRoute);
        });
    }
}
