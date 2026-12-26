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

use App\Entity\Operations\Driver;
use App\Entity\Operations\DriverAllocation;
use App\Entity\Operations\Vehicle;
use App\Entity\Organization\Organization;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @template-extends ServiceEntityRepository<DriverAllocation> */
class DriverAllocationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DriverAllocation::class);
    }

    public function hasOverlap(Driver $driver, ?Vehicle $vehicle, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): bool
    {
        $query = $this->createQueryBuilder('allocation')
            ->select('COUNT(allocation.id)')
            ->andWhere('allocation.status IN (:blockingStatuses)')
            ->andWhere('allocation.startsAt < :endsAt')
            ->andWhere('allocation.endsAt > :startsAt')
            ->setParameter('blockingStatuses', [DriverAllocation::STATUS_PENDING, DriverAllocation::STATUS_APPROVED])
            ->setParameter('startsAt', $startsAt)
            ->setParameter('endsAt', $endsAt);
        $query->andWhere(
            null === $vehicle
                ? 'allocation.driver = :driver'
                : '(allocation.driver = :driver OR allocation.vehicle = :vehicle)',
        )->setParameter('driver', $driver);
        if (null !== $vehicle) {
            $query->setParameter('vehicle', $vehicle);
        }

        return 0 < (int) $query->getQuery()->getSingleScalarResult();
    }

    /** @return list<DriverAllocation> */
    public function findVisibleFor(Organization $organization, ?\DateTimeImmutable $at = null): array
    {
        $query = $this->createQueryBuilder('allocation')
            ->where('allocation.destinationOrganization = :organization')
            ->setParameter('organization', $organization)
            ->orderBy('allocation.startsAt', 'DESC')
            ->addOrderBy('allocation.id', 'DESC');
        if (null !== $at) {
            $query->andWhere('allocation.startsAt <= :at AND allocation.endsAt > :at')->setParameter('at', $at);
        }

        return $query->getQuery()->getResult();
    }
}
