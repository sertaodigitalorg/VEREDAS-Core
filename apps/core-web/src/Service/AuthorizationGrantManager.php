<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Service;

use App\Entity\Operations\Supervisor;
use App\Entity\Organization\AuthorizationGrant;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Repository\AuthorizationGrantRepository;
use App\Repository\OrganizationRepository;
use Doctrine\ORM\EntityManagerInterface;

final class AuthorizationGrantManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrganizationRepository $organizations,
        private readonly AuthorizationGrantRepository $grants,
    ) {
    }

    public function grant(
        User $subject,
        Organization $organization,
        string $action,
        string $module,
        string $resource,
        User $author,
        ?\DateTimeImmutable $validFrom = null,
        ?\DateTimeImmutable $validUntil = null,
    ): AuthorizationGrant {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $this->entityManager->getConnection()->executeStatement(
                'LOCK TABLE organization_authorization_grant IN SHARE ROW EXCLUSIVE MODE',
            );
            $organization = $this->organizations->requireActive($organization->getId() ?? 0);
            $validFrom ??= new \DateTimeImmutable();
            if ($this->grants->hasOverlappingExactGrant(
                $subject,
                $organization,
                $action,
                $module,
                $resource,
                $validFrom,
                $validUntil,
            )) {
                throw new \DomainException('Já existe uma concessão ativa com este escopo exato.');
            }
            $grant = new AuthorizationGrant(
                $subject,
                $organization,
                $action,
                $module,
                $resource,
                $author,
                $validFrom,
                $validUntil,
            );
            $this->entityManager->persist($grant);
            $this->entityManager->flush();
            $connection->commit();

            return $grant;
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $exception;
        }
    }

    public function isGranted(
        User $subject,
        Organization $organization,
        string $action,
        string $module,
        string $resource,
        ?\DateTimeImmutable $at = null,
    ): bool {
        return $this->organizations->isActive($organization)
            && $this->grants->hasActiveExactGrant($subject, $organization, $action, $module, $resource, $at ?? new \DateTimeImmutable());
    }

    public function isSupervisorGranted(
        Supervisor $supervisor,
        Organization $organization,
        string $action,
        string $module,
        string $resource,
        ?\DateTimeImmutable $at = null,
    ): bool {
        $user = $supervisor->getUser();

        return null !== $user && $this->isGranted($user, $organization, $action, $module, $resource, $at);
    }

    public function revoke(AuthorizationGrant $grant, User $author, ?\DateTimeImmutable $at = null): void
    {
        $grant->revoke($author, $at);
        $this->entityManager->flush();
    }

    /** @return list<AuthorizationGrant> */
    public function activeGrants(User $subject, ?Organization $organization = null, ?\DateTimeImmutable $at = null): array
    {
        return $this->grants->findActiveForSubject($subject, $organization, $at);
    }
}
