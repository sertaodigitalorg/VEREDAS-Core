<?php

namespace App\Service;

use App\Entity\Operations\SupervisorSession;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;

final class SupervisorSessionAuthenticator
{
    public function __construct(
        private readonly string $supervisorPwaOrigin,
        private readonly string $managerPwaOrigin,
    ) {
    }

    public function allowsPortal(User $user, Request $request): bool
    {
        return $user->canAccessOperationsPanel()
            && $request->headers->get('Origin') === ($user->canManageOperations() ? $this->managerPwaOrigin : $this->supervisorPwaOrigin);
    }

    public function findValidSession(Request $request, EntityManagerInterface $entityManager): ?SupervisorSession
    {
        $authorization = $request->headers->get('Authorization', '');
        if (!preg_match('/^Bearer ([a-f0-9]{64})$/i', $authorization, $matches)) {
            return null;
        }

        $session = $entityManager->getRepository(SupervisorSession::class)->findOneBy([
            'tokenHash' => hash('sha256', strtolower($matches[1])),
        ]);

        if (!$session instanceof SupervisorSession
            || null === $session->getExpiresAt()
            || $session->getExpiresAt() <= new \DateTimeImmutable()
        ) {
            return null;
        }

        $supervisor = $session->getSupervisor();
        if (null === $supervisor
            || !$supervisor->isActive()
            || !$this->allowsPortal($supervisor, $request)
        ) {
            return null;
        }

        return $session;
    }
}
