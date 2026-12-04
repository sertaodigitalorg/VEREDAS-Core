<?php

namespace App\Service;

use App\Entity\Operations\Driver;
use App\Entity\Operations\DriverSession;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;

final class DriverSessionAuthenticator
{
    public function findValidSession(Request $request, EntityManagerInterface $entityManager): ?DriverSession
    {
        $authorization = $request->headers->get('Authorization', '');
        if (!preg_match('/^Bearer ([a-f0-9]{64})$/i', $authorization, $matches)) {
            return null;
        }

        $session = $entityManager->getRepository(DriverSession::class)->findOneBy([
            'tokenHash' => hash('sha256', strtolower($matches[1])),
        ]);

        if (!$session instanceof DriverSession
            || null === $session->getExpiresAt()
            || $session->getExpiresAt() <= new \DateTimeImmutable()
        ) {
            return null;
        }

        $driver = $session->getDriver();
        if (!$driver instanceof Driver || !$driver->isActive() || 'Ativo' !== $driver->getStatus()) {
            return null;
        }

        return $session;
    }
}
