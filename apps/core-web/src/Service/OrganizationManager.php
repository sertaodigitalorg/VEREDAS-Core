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

use App\Entity\Organization\Organization;
use App\Entity\Organization\OrganizationParentPeriod;
use App\Entity\Organization\OrganizationType;
use App\Entity\User;
use App\Repository\OrganizationParentPeriodRepository;
use App\Repository\OrganizationRepository;
use App\Repository\OrganizationTypeRepository;
use Doctrine\ORM\EntityManagerInterface;

final class OrganizationManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrganizationTypeRepository $types,
        private readonly OrganizationRepository $organizations,
        private readonly OrganizationParentPeriodRepository $periods,
    ) {
    }

    public function createType(string $code, string $name): OrganizationType
    {
        if (null !== $this->types->findOneBy(['code' => mb_strtolower(trim($code))])) {
            throw new \DomainException('Código de tipo organizacional já cadastrado.');
        }
        $type = new OrganizationType($code, $name);
        $this->entityManager->persist($type);
        $this->entityManager->flush();

        return $type;
    }

    public function create(string $name, OrganizationType $type, ?Organization $parent, User $author): Organization
    {
        return $this->write(function () use ($name, $type, $parent, $author): Organization {
            if (!$type->isActive()) {
                throw new \DomainException('Tipo organizacional inativo.');
            }
            if (null !== $parent) {
                $parent = $this->organizations->requireActive($parent->getId() ?? 0);
            }
            $organization = new Organization($name, $type);
            $organization->setParent($parent);
            $this->entityManager->persist($organization);
            $this->entityManager->flush();
            $this->entityManager->persist(new OrganizationParentPeriod(
                $organization,
                $parent,
                $author,
                new \DateTimeImmutable(),
            ));
            $this->entityManager->flush();

            return $organization;
        });
    }

    public function changeParent(Organization $organization, ?Organization $parent, User $author): void
    {
        $this->write(function () use ($organization, $parent, $author): void {
            $organization = $this->organizations->requireActive($organization->getId() ?? 0);
            if (null !== $parent) {
                $parent = $this->organizations->requireActive($parent->getId() ?? 0);
                $this->assertNoCycle($organization, $parent);
            }
            if ($organization->getParent()?->getId() === $parent?->getId()) {
                return;
            }

            $current = $this->periods->findOpenFor($organization);
            if (null === $current) {
                throw new \LogicException('Período histórico aberto não encontrado.');
            }
            $changedAt = new \DateTimeImmutable();
            $current->close($changedAt);
            $organization->setParent($parent);
            $this->entityManager->flush();
            $this->entityManager->persist(new OrganizationParentPeriod($organization, $parent, $author, $changedAt));
            $this->entityManager->flush();
        });
    }

    public function inactivate(Organization $organization): void
    {
        $this->write(function () use ($organization): void {
            $organization = $this->organizations->requireActive($organization->getId() ?? 0);
            if ($this->organizations->hasActiveChild($organization)) {
                throw new \DomainException('Organização possui filhas ativas.');
            }
            $organization->inactivate();
            $this->entityManager->flush();
        });
    }

    private function assertNoCycle(Organization $organization, Organization $parent): void
    {
        $candidate = $parent;
        $visited = [];
        while (true) {
            $this->entityManager->refresh($candidate);
            $candidateId = $candidate->getId();
            if ($candidateId === $organization->getId()) {
                throw new \DomainException('A alteração criaria um ciclo.');
            }
            if (null === $candidateId || isset($visited[$candidateId])) {
                throw new \LogicException('Hierarquia organizacional corrompida.');
            }
            $visited[$candidateId] = true;
            $next = $candidate->getParent();
            if (null === $next) {
                return;
            }
            $candidate = $next;
        }
    }

    private function write(callable $operation): mixed
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'LOCK TABLE organization IN SHARE ROW EXCLUSIVE MODE',
            );
            $result = $operation();
            $connection->commit();

            return $result;
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $exception;
        }
    }
}
