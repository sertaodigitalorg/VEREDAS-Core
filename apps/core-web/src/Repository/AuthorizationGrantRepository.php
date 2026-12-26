<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Repository;

use App\Entity\Organization\AuthorizationGrant;
use App\Entity\Organization\Organization;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @template-extends ServiceEntityRepository<AuthorizationGrant> */
class AuthorizationGrantRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuthorizationGrant::class);
    }

    public function hasActiveExactGrant(
        User $subject,
        Organization $organization,
        string $action,
        string $module,
        string $resource,
        \DateTimeImmutable $at = new \DateTimeImmutable(),
    ): bool {
        return 0 < (int) $this->createQueryBuilder('grant')
            ->select('COUNT(grant.id)')
            ->where('grant.subject = :subject')
            ->andWhere('grant.organization = :organization')
            ->andWhere('grant.action = :action')
            ->andWhere('grant.module = :module')
            ->andWhere('grant.resource = :resource')
            ->andWhere('grant.validFrom <= :at')
            ->andWhere('(grant.validUntil IS NULL OR grant.validUntil > :at)')
            ->andWhere('(grant.revokedAt IS NULL OR grant.revokedAt > :at)')
            ->setParameter('subject', $subject)
            ->setParameter('organization', $organization)
            ->setParameter('action', mb_strtolower(trim($action)))
            ->setParameter('module', mb_strtolower(trim($module)))
            ->setParameter('resource', mb_strtolower(trim($resource)))
            ->setParameter('at', $at)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function hasOverlappingExactGrant(
        User $subject,
        Organization $organization,
        string $action,
        string $module,
        string $resource,
        \DateTimeImmutable $validFrom,
        ?\DateTimeImmutable $validUntil,
    ): bool {
        $query = $this->createQueryBuilder('grant')
            ->select('COUNT(grant.id)')
            ->where('grant.subject = :subject')
            ->andWhere('grant.organization = :organization')
            ->andWhere('grant.action = :action')
            ->andWhere('grant.module = :module')
            ->andWhere('grant.resource = :resource')
            ->andWhere('(grant.validUntil IS NULL OR grant.validUntil > :validFrom)')
            ->andWhere('(grant.revokedAt IS NULL OR grant.revokedAt > :validFrom)')
            ->setParameter('subject', $subject)
            ->setParameter('organization', $organization)
            ->setParameter('action', mb_strtolower(trim($action)))
            ->setParameter('module', mb_strtolower(trim($module)))
            ->setParameter('resource', mb_strtolower(trim($resource)))
            ->setParameter('validFrom', $validFrom);
        if (null !== $validUntil) {
            $query->andWhere('grant.validFrom < :validUntil')->setParameter('validUntil', $validUntil);
        }

        return 0 < (int) $query->getQuery()->getSingleScalarResult();
    }

    /** @return list<AuthorizationGrant> */
    public function findActiveForSubject(User $subject, ?Organization $organization = null, ?\DateTimeImmutable $at = null): array
    {
        $at ??= new \DateTimeImmutable();
        $query = $this->createQueryBuilder('grant')
            ->where('grant.subject = :subject')
            ->andWhere('grant.validFrom <= :at')
            ->andWhere('(grant.validUntil IS NULL OR grant.validUntil > :at)')
            ->andWhere('(grant.revokedAt IS NULL OR grant.revokedAt > :at)')
            ->setParameter('subject', $subject)
            ->setParameter('at', $at);
        if (null !== $organization) {
            $query->andWhere('grant.organization = :organization')->setParameter('organization', $organization);
        }

        return $query->orderBy('grant.organization', 'ASC')->addOrderBy('grant.id', 'ASC')->getQuery()->getResult();
    }
}
