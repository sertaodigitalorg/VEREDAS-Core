<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Service;

use App\Entity\Operations\Driver;
use App\Entity\Operations\DriverAllocation;
use App\Entity\Operations\Vehicle;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Service\AuthorizationGrantManager;
use App\Service\DriverAllocationManager;
use App\Service\OrganizationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DriverAllocationManagerTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private DriverAllocationManager $allocations;
    private AuthorizationGrantManager $grants;
    private User $admin;
    private Organization $source;
    private Organization $destination;
    private Driver $driver;
    private Vehicle $vehicle;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->allocations = self::getContainer()->get(DriverAllocationManager::class);
        $this->grants = self::getContainer()->get(AuthorizationGrantManager::class);
        $this->admin = $this->user('allocation_admin_'.bin2hex(random_bytes(3)));
        $organizations = self::getContainer()->get(OrganizationManager::class);
        $type = $organizations->createType('allocation_'.bin2hex(random_bytes(3)), 'Tipo alocação');
        $this->source = $organizations->create('Origem', $type, null, $this->admin);
        $this->destination = $organizations->create('Destino', $type, null, $this->admin);
        $this->driver = new Driver();
        $this->driver->setFullName('Motorista emprestado');
        $this->driver->setCpf(str_pad((string) random_int(0, 99_999_999_999), 11, '0', \STR_PAD_LEFT));
        $this->driver->setCnh('CNH-'.bin2hex(random_bytes(4)));
        $this->driver->setCnhExpiryDate(new \DateTimeImmutable('2035-12-31'));
        $this->driver->setCnhCategory('D');
        $this->driver->setOrganization($this->source);
        $this->vehicle = new Vehicle();
        $this->vehicle->setPlate('ALC'.strtoupper(bin2hex(random_bytes(2))));
        $this->vehicle->setModel('Van');
        $this->vehicle->setCapacity(10);
        $this->vehicle->setRequiredCnhCategory('C');
        $this->entityManager->persist($this->driver);
        $this->entityManager->persist($this->vehicle);
        $this->entityManager->flush();
    }

    public function testApprovedAllocationRejectsDriverAndVehicleOverlapWithoutChangingHome(): void
    {
        $this->grant('driver_allocation_request');
        $this->grant('driver_allocation_approve');
        $start = new \DateTimeImmutable('2030-01-01 08:00:00+00:00');
        $end = new \DateTimeImmutable('2030-01-01 18:00:00+00:00');
        $allocation = $this->allocations->request(
            $this->destination,
            $this->driver,
            $this->vehicle,
            $start,
            $end,
            'Cobertura temporária',
            $this->admin,
        );
        $this->allocations->approve($allocation, $this->admin);

        self::assertSame(DriverAllocation::STATUS_APPROVED, $allocation->getStatus());
        self::assertSame($this->source->getId(), $this->driver->getOrganization()?->getId());
        self::assertSame($this->admin->getId(), $allocation->getApprover()?->getId());
        self::assertTrue($this->allocations->canStart($allocation, $start));
        self::assertFalse($this->allocations->canStart($allocation, $end));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('sobreposta');
        $this->allocations->request(
            $this->destination,
            $this->driver,
            null,
            $end->modify('-1 hour'),
            $end->modify('+1 hour'),
            'Motorista em conflito',
            $this->admin,
        );
    }

    public function testVehicleOverlapRejectsDifferentDriver(): void
    {
        $this->grant('driver_allocation_request');
        $start = new \DateTimeImmutable('2030-02-01 08:00:00+00:00');
        $end = new \DateTimeImmutable('2030-02-01 12:00:00+00:00');
        $this->allocations->request($this->destination, $this->driver, $this->vehicle, $start, $end, 'Primeiro', $this->admin);
        $other = clone $this->driver;
        $otherDriver = new Driver();
        $otherDriver->setFullName('Segundo motorista');
        $otherDriver->setCpf(str_pad((string) random_int(0, 99_999_999_999), 11, '0', \STR_PAD_LEFT));
        $otherDriver->setCnh('CNH-'.bin2hex(random_bytes(4)));
        $otherDriver->setCnhExpiryDate(new \DateTimeImmutable('2035-12-31'));
        $otherDriver->setCnhCategory('D');
        $otherDriver->setOrganization($this->source);
        $this->entityManager->persist($otherDriver);
        $this->entityManager->flush();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('sobreposta');
        $this->allocations->request(
            $this->destination,
            $otherDriver,
            $this->vehicle,
            $start->modify('+1 hour'),
            $end->modify('-1 hour'),
            'Veículo em conflito',
            $this->admin,
        );
    }

    public function testUnauthorizedOtherOrgIsRejected(): void
    {
        $organizations = self::getContainer()->get(OrganizationManager::class);
        $type = $organizations->createType('allocation_other_'.bin2hex(random_bytes(3)), 'Outro tipo');
        $other = $organizations->create('Outro destino', $type, null, $this->admin);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Sem autorização');
        $this->allocations->request(
            $other,
            $this->driver,
            null,
            new \DateTimeImmutable('2030-03-01 08:00:00+00:00'),
            new \DateTimeImmutable('2030-03-01 12:00:00+00:00'),
            'Sem concessão',
            $this->admin,
        );
    }

    public function testRejectRevocationAndGrantExpiryPreserveHistoryAndDenyNewAssignment(): void
    {
        $requestGrant = $this->grant('driver_allocation_request', new \DateTimeImmutable('-1 minute'), new \DateTimeImmutable('+2 minutes'));
        $this->grant('driver_allocation_approve');
        $this->grant('driver_allocation_revoke');
        $start = new \DateTimeImmutable();
        $end = $start->modify('+1 hour');
        $rejected = $this->allocations->request($this->destination, $this->driver, null, $end, $end->modify('+1 hour'), 'Será recusado', $this->admin);
        $this->allocations->reject($rejected, $this->admin);
        self::assertSame(DriverAllocation::STATUS_REJECTED, $rejected->getStatus());

        $approved = $this->allocations->request($this->destination, $this->driver, null, $start, $end, 'Será revogado', $this->admin);
        $this->allocations->approve($approved, $this->admin);
        self::assertTrue($this->allocations->canStart($approved, $start));
        $this->grants->revoke($requestGrant, $this->admin);
        self::assertFalse($this->allocations->canStart($approved, $start->modify('+1 second')));

        $this->allocations->revoke($approved, $this->admin, 'operations', $start->modify('+2 seconds'));
        self::assertSame(DriverAllocation::STATUS_REVOKED, $approved->getStatus());
        self::assertSame($this->admin->getId(), $approved->getRequestedBy()->getId());
        self::assertNotNull($approved->getRevokedAt());
        self::assertNotNull($this->entityManager->find(DriverAllocation::class, $rejected->getId()));
        self::assertNotNull($this->entityManager->find(DriverAllocation::class, $approved->getId()));
    }

    private function grant(
        string $action,
        ?\DateTimeImmutable $validFrom = null,
        ?\DateTimeImmutable $validUntil = null,
    ): \App\Entity\Organization\AuthorizationGrant {
        return $this->grants->grant(
            $this->admin,
            $this->destination,
            $action,
            'operations',
            'driver',
            $this->admin,
            $validFrom,
            $validUntil,
        );
    }

    private function user(string $username): User
    {
        $user = new User();
        $user->setFullName('Usuário '.$username);
        $user->setUsername($username);
        $user->setEmail($username.'@example.test');
        $user->setPassword('not-used');
        $user->setRoles([User::ROLE_MANAGER]);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
