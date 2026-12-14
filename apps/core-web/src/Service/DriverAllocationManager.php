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
use App\Entity\Operations\DriverAllocation;
use App\Entity\Operations\Vehicle;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Repository\DriverAllocationRepository;
use App\Repository\OrganizationRepository;
use Doctrine\ORM\EntityManagerInterface;

final class DriverAllocationManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrganizationRepository $organizations,
        private readonly DriverAllocationRepository $allocations,
        private readonly AuthorizationGrantManager $grants,
    ) {
    }

    public function request(
        Organization $destination,
        Driver $driver,
        ?Vehicle $vehicle,
        \DateTimeImmutable $startsAt,
        \DateTimeImmutable $endsAt,
        string $reason,
        User $requester,
        string $module = 'operations',
    ): DriverAllocation {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement('LOCK TABLE operations_driver_allocation IN SHARE ROW EXCLUSIVE MODE');
            $destination = $this->organizations->requireActive($destination->getId() ?? 0);
            $source = $driver->getOrganization();
            if (null === $source || !$source->isActive()) {
                throw new \DomainException('Motorista sem organização de origem ativa.');
            }
            if ($source->getId() === $destination->getId()) {
                throw new \DomainException('A destinação temporária deve ser outra organização.');
            }
            if (!$this->grants->isGranted($requester, $destination, 'driver_allocation_request', $module, 'driver')) {
                throw new \DomainException('Sem autorização para solicitar alocação nesta organização.');
            }
            if ($this->allocations->hasOverlap($driver, $vehicle, $startsAt, $endsAt)) {
                throw new \DomainException('Motorista ou veículo já possui alocação sobreposta.');
            }
            if (null !== $vehicle && !$driver->canDriveCategory($vehicle->getRequiredCnhCategory())) {
                throw new \DomainException('A categoria da CNH não é compatível com o veículo.');
            }
            $allocation = new DriverAllocation($source, $destination, $driver, $vehicle, $startsAt, $endsAt, $reason, $requester);
            $this->entityManager->persist($allocation);
            $this->entityManager->flush();
            $connection->commit();

            return $allocation;
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $exception;
        }
    }

    public function approve(DriverAllocation $allocation, User $approver, string $module = 'operations'): void
    {
        $this->authorizeDecision($allocation, $approver, 'driver_allocation_approve', $module);
        $allocation->approve($approver);
        $this->entityManager->flush();
    }

    public function reject(DriverAllocation $allocation, User $reviewer, string $module = 'operations'): void
    {
        $this->authorizeDecision($allocation, $reviewer, 'driver_allocation_approve', $module);
        $allocation->reject($reviewer);
        $this->entityManager->flush();
    }

    public function revoke(DriverAllocation $allocation, User $reviewer, string $module = 'operations', ?\DateTimeImmutable $at = null): void
    {
        $this->authorizeDecision($allocation, $reviewer, 'driver_allocation_revoke', $module);
        $allocation->revoke($reviewer, $at);
        $this->entityManager->flush();
    }

    public function canStart(DriverAllocation $allocation, ?\DateTimeImmutable $at = null): bool
    {
        $at ??= new \DateTimeImmutable();

        return $allocation->allowsNewAssignmentAt($at)
            && $this->grants->isGranted(
                $allocation->getRequestedBy(),
                $allocation->getDestinationOrganization(),
                'driver_allocation_request',
                'operations',
                'driver',
                $at,
            );
    }

    private function authorizeDecision(DriverAllocation $allocation, User $actor, string $action, string $module): void
    {
        $destination = $allocation->getDestinationOrganization();
        if (!$this->grants->isGranted($actor, $destination, $action, $module, 'driver')) {
            throw new \DomainException('Sem autorização para decidir nesta organização.');
        }
    }
}
