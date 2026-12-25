<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Operations\Vehicle;
use App\Entity\Operations\VehicleHistory;
use Doctrine\ORM\EntityManagerInterface;

final class FleetManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function recordSnapshot(
        Vehicle $vehicle,
        ?string $reason = null,
        ?string $recordedBy = null,
        ?\DateTimeImmutable $recordedAt = null,
    ): VehicleHistory {
        $entry = new VehicleHistory($vehicle, $reason, $recordedBy, $recordedAt);
        $this->entityManager->persist($entry);
        $this->entityManager->flush();

        return $entry;
    }

    /**
     * @return list<VehicleHistory>
     */
    public function historyFor(Vehicle $vehicle): array
    {
        /** @var list<VehicleHistory> $entries */
        $entries = $this->entityManager->getRepository(VehicleHistory::class)->findBy(
            ['vehicle' => $vehicle],
            ['id' => 'DESC'],
        );

        return $entries;
    }

    /**
     * @return list<Vehicle>
     */
    public function findAvailableVehicles(?\DateTimeImmutable $referenceDate = null): array
    {
        /** @var list<Vehicle> $vehicles */
        $vehicles = $this->entityManager->getRepository(Vehicle::class)->createQueryBuilder('v')
            ->andWhere('v.isActive = :active')
            ->andWhere('v.operationalStatus IN (:statuses)')
            ->setParameter('active', true)
            ->setParameter('statuses', Vehicle::AVAILABLE_STATUSES)
            ->orderBy('v.plate', 'ASC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter(
            $vehicles,
            static fn (Vehicle $vehicle): bool => $vehicle->isAvailableForOperation($referenceDate),
        ));
    }
}
