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
use App\Entity\Operations\DriverOrganizationPeriod;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @template-extends ServiceEntityRepository<DriverOrganizationPeriod> */
class DriverOrganizationPeriodRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DriverOrganizationPeriod::class);
    }

    public function findOpenFor(Driver $driver): ?DriverOrganizationPeriod
    {
        return $this->findOneBy(['driver' => $driver, 'validUntil' => null]);
    }
}
