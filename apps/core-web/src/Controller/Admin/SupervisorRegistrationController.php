<?php

namespace App\Controller\Admin;

use App\Entity\Operations\SupervisorRegistrationRequest;
use App\Entity\Operations\Supervisor;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/supervisor-registrations')]
#[IsGranted(User::ROLE_ADMIN)]
final class SupervisorRegistrationController extends AbstractController
{
    #[Route('', name: 'admin_supervisor_registration_index', methods: ['GET'])]
    public function index(EntityManagerInterface $entityManager): Response
    {
        $requests = $entityManager->getRepository(SupervisorRegistrationRequest::class)->findBy(
            ['status' => SupervisorRegistrationRequest::STATUS_PENDING],
            ['createdAt' => 'ASC'],
        );

        return $this->render('admin/supervisor_registration/index.html.twig', [
            'requests' => $requests,
        ]);
    }

    #[Route('/{id}/approve', name: 'admin_supervisor_registration_approve', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function approve(
        Request $request,
        EntityManagerInterface $entityManager,
        UserRepository $users,
        #[CurrentUser] User $admin,
        int $id,
    ): Response {
        $registration = $entityManager->getRepository(SupervisorRegistrationRequest::class)->find($id);
        if (!$registration instanceof SupervisorRegistrationRequest
            || SupervisorRegistrationRequest::STATUS_PENDING !== $registration->getStatus()
        ) {
            $this->addFlash('warning', 'Essa solicitacao nao esta mais pendente.');

            return $this->redirectToRoute('admin_supervisor_registration_index');
        }

        if (!$this->isCsrfTokenValid('approve_supervisor_'.$id, $request->getPayload()->get('token'))) {
            $this->addFlash('danger', 'Nao foi possivel validar a aprovacao.');

            return $this->redirectToRoute('admin_supervisor_registration_index');
        }

        if (null !== $users->findOneBy(['username' => $registration->getUsername()])
            || null !== $users->findOneBy(['email' => $registration->getEmail()])
            || null !== $entityManager->getRepository(Supervisor::class)->findOneBy(['cpf' => $registration->getCpf()])
        ) {
            $this->addFlash('danger', 'Ja existe uma conta ou cadastro de supervisor com os dados informados. Ajuste o cadastro antes de aprovar.');

            return $this->redirectToRoute('admin_supervisor_registration_index');
        }

        $passwordHash = $registration->getPasswordHash();
        if (null === $passwordHash) {
            $this->addFlash('danger', 'A solicitacao nao possui uma credencial valida e nao pode ser aprovada.');

            return $this->redirectToRoute('admin_supervisor_registration_index');
        }

        $supervisor = new User();
        $supervisor->setFullName($registration->getFullName());
        $supervisor->setUsername($registration->getUsername());
        $supervisor->setEmail($registration->getEmail());
        $supervisor->setPassword($passwordHash);
        $supervisor->setRoles([User::ROLE_SUPERVISOR]);

        $supervisorRecord = new Supervisor();
        $supervisorRecord->setUser($supervisor);
        $supervisorRecord->setFullName($registration->getFullName());
        $supervisorRecord->setCpf($registration->getCpf());
        $supervisorRecord->setPhone($registration->getPhone());

        $registration->review(SupervisorRegistrationRequest::STATUS_APPROVED, $admin);
        $entityManager->persist($supervisor);
        $entityManager->persist($supervisorRecord);
        $entityManager->flush();

        $this->addFlash('success', 'Supervisor aprovado. Ele ja pode entrar na PWA Supervisor.');

        return $this->redirectToRoute('admin_operations_registry', ['slug' => 'monitores'], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/reject', name: 'admin_supervisor_registration_reject', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function reject(
        Request $request,
        EntityManagerInterface $entityManager,
        #[CurrentUser] User $admin,
        int $id,
    ): Response {
        $registration = $entityManager->getRepository(SupervisorRegistrationRequest::class)->find($id);
        if (!$registration instanceof SupervisorRegistrationRequest
            || SupervisorRegistrationRequest::STATUS_PENDING !== $registration->getStatus()
        ) {
            $this->addFlash('warning', 'Essa solicitacao nao esta mais pendente.');

            return $this->redirectToRoute('admin_supervisor_registration_index');
        }

        if (!$this->isCsrfTokenValid('reject_supervisor_'.$id, $request->getPayload()->get('token'))) {
            $this->addFlash('danger', 'Nao foi possivel validar a rejeicao.');

            return $this->redirectToRoute('admin_supervisor_registration_index');
        }

        $registration->review(SupervisorRegistrationRequest::STATUS_REJECTED, $admin);
        $entityManager->flush();

        $this->addFlash('success', 'Solicitacao de supervisor recusada.');

        return $this->redirectToRoute('admin_supervisor_registration_index');
    }
}
