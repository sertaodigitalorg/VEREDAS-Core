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
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/** @template-extends ServiceEntityRepository<Organization> */
class OrganizationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Organization::class);
    }

    public function requireActive(int $id): Organization
    {
        $organization = $this->createQueryBuilder('organization')
            ->where('organization.id = :id')
            ->andWhere('organization.active = TRUE')
            ->setParameter('id', $id)
            ->setMaxResults(1)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
        if (null === $organization) {
            throw new \DomainException('Organização inexistente ou inativa.');
        }

        return $organization;
    }

    public function isActive(Organization $organization): bool
    {
        try {
            $this->requireActive($organization->getId() ?? 0);

            return true;
        } catch (\DomainException) {
            return false;
        }
    }

    public function hasActiveChild(Organization $organization): bool
    {
        return 0 < (int) $this->createQueryBuilder('organization')
            ->select('COUNT(organization.id)')
            ->where('organization.parent = :parent')
            ->andWhere('organization.active = TRUE')
            ->setParameter('parent', $organization)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
