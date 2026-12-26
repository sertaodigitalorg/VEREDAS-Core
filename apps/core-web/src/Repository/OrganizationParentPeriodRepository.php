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

use App\Entity\Organization\Organization;
use App\Entity\Organization\OrganizationParentPeriod;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/** @template-extends ServiceEntityRepository<OrganizationParentPeriod> */
class OrganizationParentPeriodRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OrganizationParentPeriod::class);
    }

    public function findOpenFor(Organization $organization): ?OrganizationParentPeriod
    {
        return $this->createQueryBuilder('period')
            ->where('period.organization = :organization')
            ->andWhere('period.validUntil IS NULL')
            ->setParameter('organization', $organization)
            ->setMaxResults(1)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }
}
