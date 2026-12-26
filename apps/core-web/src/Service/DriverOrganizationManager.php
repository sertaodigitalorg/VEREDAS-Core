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

use App\Entity\Operations\Driver;
use App\Entity\Operations\DriverOrganizationPeriod;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Repository\DriverOrganizationPeriodRepository;
use App\Repository\OrganizationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class DriverOrganizationManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrganizationRepository $organizations,
        private readonly DriverOrganizationPeriodRepository $periods,
    ) {
    }

    public function assign(Driver $driver, Organization $organization, User $author): void
    {
        $this->entityManager->wrapInTransaction(function () use ($driver, $organization, $author): void {
            $organization = $this->organizations->requireActive($organization->getId() ?? 0);
            $this->entityManager->persist($driver);
            if (null === $driver->getId()) {
                $this->entityManager->flush();
            } else {
                $this->entityManager->lock($driver, LockMode::PESSIMISTIC_WRITE);
            }

            $now = new \DateTimeImmutable();
            $current = $this->periods->findOpenFor($driver);
            if (null !== $current) {
                if ($current->getOrganization()->getId() === $organization->getId()) {
                    $driver->setOrganization($organization);

                    return;
                }
                $current->close($now);
            }
            $driver->setOrganization($organization);
            $this->entityManager->flush();
            $this->entityManager->persist(new DriverOrganizationPeriod($driver, $organization, $author, $now));
            $driver->touch();
            $this->entityManager->flush();
        });
    }
}
