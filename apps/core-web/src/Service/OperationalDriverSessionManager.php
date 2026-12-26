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
use App\Entity\Operations\OperationalDriverSession;
use App\Entity\Operations\Vehicle;
use App\Entity\Organization\Organization;
use App\Repository\AuthorizationGrantRepository;
use App\Repository\DriverAllocationRepository;
use App\Repository\DriverOrganizationPeriodRepository;
use App\Repository\OperationalDriverSessionRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class OperationalDriverSessionManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OperationalDriverSessionRepository $sessions,
        private readonly DriverAllocationRepository $allocations,
        private readonly DriverOrganizationPeriodRepository $homePeriods,
        private readonly AuthorizationGrantRepository $grants,
        private readonly string $operationTimezone = 'America/Sao_Paulo',
    ) {
    }

    /** @return array{Organization, ?DriverAllocation} */
    public function assertEligible(Driver $driver, Vehicle $vehicle, ?\DateTimeImmutable $at = null): array
    {
        $at ??= new \DateTimeImmutable();
        $cnhDate = $driver->getCnhExpiryDate();
        $operationDate = $at->setTimezone(new \DateTimeZone($this->operationTimezone))->format('Y-m-d');
        if (null === $cnhDate || $cnhDate->format('Y-m-d') < $operationDate) {
            throw new \DomainException('A CNH está vencida ou sem validade cadastrada.');
        }
        if (!$vehicle->isActive() || 'Ativo' !== $vehicle->getOperationalStatus()) {
            throw new \DomainException('Veículo inativo ou indisponível.');
        }
        if (!$driver->canDriveCategory($vehicle->getRequiredCnhCategory())) {
            throw new \DomainException('A categoria da CNH do motorista não é compatível com o veículo.');
        }
        $home = $driver->getOrganization();
        if (null === $home || !$home->isActive()) {
            throw new \DomainException('Motorista sem organização de origem ativa.');
        }
        $allocation = $driver->getCurrentAllocation();
        if (null !== $allocation && (
            !$allocation->allowsNewAssignmentAt($at)
            || (null !== $allocation->getVehicle() && $allocation->getVehicle()->getId() !== $vehicle->getId())
        )) {
            throw new \DomainException('A alocação selecionada expirou, foi revogada ou não cobre o veículo.');
        }
        $allocation ??= $this->activeAllocation($driver, $vehicle, $at);
        if (null !== $allocation) {
            $granted = $this->grants->hasActiveExactGrant(
                $allocation->getRequestedBy(),
                $allocation->getDestinationOrganization(),
                'driver_allocation_request',
                'operations',
                'driver',
                $at,
            );
            if (!$granted) {
                throw new \DomainException('A autorização da alocação expirou ou foi revogada.');
            }

            return [$allocation->getDestinationOrganization(), $allocation];
        }

        $period = $this->homePeriods->findOpenFor($driver);
        $module = $driver->getAdministrativeModule();
        if (null === $period || null === $module
            || !$this->grants->hasActiveExactGrant(
                $period->getChangedBy(),
                $home,
                'driver_create',
                $module,
                'driver',
                $at,
            )
        ) {
            throw new \DomainException('Sem concessão ativa para operar na organização de origem.');
        }

        return [$home, null];
    }

    public function open(Driver $driver, Vehicle $vehicle, ?\DateTimeImmutable $at = null): OperationalDriverSession
    {
        $connection = $this->entityManager->getConnection();
        if ($connection->isTransactionActive()) {
            return $this->openLocked($driver, $vehicle, $at);
        }
        $connection->beginTransaction();
        try {
            $session = $this->openLocked($driver, $vehicle, $at);
            $connection->commit();

            return $session;
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $exception;
        }
    }

    public function closeForDriver(Driver $driver, ?\DateTimeImmutable $at = null): ?OperationalDriverSession
    {
        $connection = $this->entityManager->getConnection();
        if ($connection->isTransactionActive()) {
            return $this->closeLocked($driver, $at);
        }
        $connection->beginTransaction();
        try {
            $session = $this->closeLocked($driver, $at);
            $connection->commit();

            return $session;
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $exception;
        }
    }

    private function openLocked(Driver $driver, Vehicle $vehicle, ?\DateTimeImmutable $at): OperationalDriverSession
    {
        $driverId = $driver->getId() ?? 0;
        $vehicleId = $vehicle->getId() ?? 0;
        $ids = [$driverId, $vehicleId];
        sort($ids, \SORT_NUMERIC);
        foreach (array_unique($ids) as $id) {
            $this->entityManager->getConnection()->executeStatement(
                'SELECT pg_advisory_xact_lock(?, ?)',
                [24020, $id],
            );
        }
        $lockedDriver = $this->entityManager->find(Driver::class, $driverId, LockMode::PESSIMISTIC_WRITE);
        $lockedVehicle = $this->entityManager->find(Vehicle::class, $vehicleId, LockMode::PESSIMISTIC_WRITE);
        if (!$lockedDriver instanceof Driver || !$lockedVehicle instanceof Vehicle) {
            throw new \DomainException('Motorista ou veículo não encontrado.');
        }
        if (null !== $this->sessions->findActiveForDriver($lockedDriver)) {
            throw new \DomainException('Motorista já possui sessão operacional ativa.');
        }
        if (null !== $this->sessions->findActiveForVehicle($lockedVehicle)) {
            throw new \DomainException('Veículo já possui sessão operacional ativa.');
        }
        [$organization, $allocation] = $this->assertEligible($lockedDriver, $lockedVehicle, $at);
        $session = new OperationalDriverSession(
            $lockedDriver,
            $lockedVehicle,
            $organization,
            $allocation,
            openedByDriver: $lockedDriver,
            startedAt: $at,
        );
        $this->entityManager->persist($session);
        $this->entityManager->flush();

        return $session;
    }

    private function closeLocked(Driver $driver, ?\DateTimeImmutable $at): ?OperationalDriverSession
    {
        $driver = $this->entityManager->find(Driver::class, $driver->getId(), LockMode::PESSIMISTIC_WRITE);
        if (!$driver instanceof Driver) {
            throw new \DomainException('Motorista não encontrado.');
        }
        $session = $this->sessions->findActiveForDriver($driver);
        if (null !== $session) {
            $session->close($at);
            $this->entityManager->flush();
        }

        return $session;
    }

    private function activeAllocation(Driver $driver, Vehicle $vehicle, \DateTimeImmutable $at): ?DriverAllocation
    {
        $candidates = array_filter(
            $this->allocations->findBy(['driver' => $driver, 'status' => DriverAllocation::STATUS_APPROVED]),
            static fn (DriverAllocation $allocation): bool => $allocation->allowsNewAssignmentAt($at)
                && (null === $allocation->getVehicle() || $allocation->getVehicle()->getId() === $vehicle->getId()),
        );
        if (\count($candidates) > 1) {
            throw new \DomainException('Mais de uma alocação ativa corresponde ao motorista e veículo.');
        }

        return array_values($candidates)[0] ?? null;
    }
}
