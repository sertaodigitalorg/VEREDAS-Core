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
use App\Entity\Operations\OperationalDriverSession;
use App\Entity\Operations\Vehicle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @template-extends ServiceEntityRepository<OperationalDriverSession> */
class OperationalDriverSessionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OperationalDriverSession::class);
    }

    public function findActiveForDriver(Driver $driver): ?OperationalDriverSession
    {
        return $this->findOneBy(['driver' => $driver, 'status' => OperationalDriverSession::STATUS_ACTIVE, 'endedAt' => null]);
    }

    public function findActiveForVehicle(Vehicle $vehicle): ?OperationalDriverSession
    {
        return $this->findOneBy(['vehicle' => $vehicle, 'status' => OperationalDriverSession::STATUS_ACTIVE, 'endedAt' => null]);
    }
}
