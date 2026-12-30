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
use App\Entity\Operations\OperationalDriverSession;
use App\Entity\Operations\Vehicle;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Service\AuthorizationGrantManager;
use App\Service\DriverAllocationManager;
use App\Service\DriverOrganizationManager;
use App\Service\OperationalDriverSessionManager;
use App\Service\OrganizationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class OperationalDriverSessionManagerTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private OperationalDriverSessionManager $manager;
    private AuthorizationGrantManager $grants;
    private User $author;
    private Organization $home;
    private Organization $destination;
    private Driver $driver;
    private Vehicle $vehicle;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->manager = self::getContainer()->get(OperationalDriverSessionManager::class);
        $this->grants = self::getContainer()->get(AuthorizationGrantManager::class);
        $this->author = $this->user('operational_author_'.bin2hex(random_bytes(3)));
        $organizations = self::getContainer()->get(OrganizationManager::class);
        $type = $organizations->createType('operational_'.bin2hex(random_bytes(3)), 'Operacional');
        $this->home = $organizations->create('Origem operacional', $type, null, $this->author);
        $this->destination = $organizations->create('Destino operacional', $type, null, $this->author);
        $this->driver = new Driver();
        $this->driver->setFullName('Motorista operacional');
        $this->driver->setCpf(str_pad((string) random_int(0, 99_999_999_999), 11, '0', \STR_PAD_LEFT));
        $this->driver->setCnh('CNH-'.bin2hex(random_bytes(4)));
        $this->driver->setCnhExpiryDate(new \DateTimeImmutable('2035-12-31'));
        $this->driver->setCnhCategory('D');
        $this->driver->setAdministrativeModule('education');
        $this->vehicle = new Vehicle();
        $this->vehicle->setPlate('OPS'.strtoupper(bin2hex(random_bytes(3))));
        $this->vehicle->setModel('Veículo operacional');
        $this->vehicle->setCapacity(10);
        $this->vehicle->setRequiredCnhCategory('C');
        $this->vehicle->setOperationalStatus('Ativo');
        $this->entityManager->persist($this->driver);
        $this->entityManager->persist($this->vehicle);
        $this->entityManager->flush();
        self::getContainer()->get(DriverOrganizationManager::class)->assign($this->driver, $this->home, $this->author);
        $this->entityManager->flush();
    }

    public function testHomeOpenCloseAndHistoryPreservation(): void
    {
        $grant = $this->grants->grant(
            $this->author,
            $this->home,
            'driver_create',
            'education',
            'driver',
            $this->author,
        );
        $session = $this->manager->open($this->driver, $this->vehicle);
        self::assertTrue($session->isActive());
        self::assertSame($this->home->getId(), $session->getOrganization()->getId());
        self::assertNull($session->getAllocation());
        self::assertSame($this->driver->getId(), $session->getOpenedByDriver()?->getId());
        self::assertSame(1, $session->getRevision());
        self::assertNotSame('', $session->getOccurrence());

        $this->manager->closeForDriver($this->driver);
        self::assertSame(OperationalDriverSession::STATUS_CLOSED, $session->getStatus());
        self::assertNotNull($session->getEndedAt());
        self::assertSame(2, $session->getRevision());
        self::assertNotNull($this->entityManager->find(OperationalDriverSession::class, $session->getId()));
        $this->grants->revoke($grant, $this->author);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('concessão ativa');
        $this->manager->open($this->driver, $this->vehicle);
    }

    public function testActiveAllocationRequiredForDestinationAndExpiryBlocksNewOpen(): void
    {
        $requestGrant = $this->grants->grant(
            $this->author,
            $this->destination,
            'driver_allocation_request',
            'operations',
            'driver',
            $this->author,
            new \DateTimeImmutable('-1 minute'),
            new \DateTimeImmutable('+1 minute'),
        );
        $this->grants->grant($this->author, $this->destination, 'driver_allocation_approve', 'operations', 'driver', $this->author);
        $allocation = self::getContainer()->get(DriverAllocationManager::class)->request(
            $this->destination,
            $this->driver,
            $this->vehicle,
            new \DateTimeImmutable('-1 minute'),
            new \DateTimeImmutable('+1 minute'),
            'Operação de destino',
            $this->author,
        );
        self::getContainer()->get(DriverAllocationManager::class)->approve($allocation, $this->author);
        $this->driver->setCurrentAllocation($allocation);
        $this->entityManager->flush();
        $session = $this->manager->open($this->driver, $this->vehicle, new \DateTimeImmutable());
        self::assertSame($allocation->getId(), $session->getAllocation()?->getId());
        self::assertSame($this->destination->getId(), $session->getOrganization()->getId());
        $this->manager->closeForDriver($this->driver);

        $this->grants->revoke($requestGrant, $this->author);
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('autorização da alocação');
        $this->manager->open($this->driver, $this->vehicle);
    }

    public function testExpiredSelectedAllocationCannotFallBackToHome(): void
    {
        $this->grants->grant($this->author, $this->home, 'driver_create', 'education', 'driver', $this->author);
        $this->grants->grant($this->author, $this->destination, 'driver_allocation_request', 'operations', 'driver', $this->author);
        $allocation = self::getContainer()->get(DriverAllocationManager::class)->request(
            $this->destination,
            $this->driver,
            $this->vehicle,
            new \DateTimeImmutable('-2 minutes'),
            new \DateTimeImmutable('-1 minute'),
            'Alocação encerrada',
            $this->author,
        );
        $this->driver->setCurrentAllocation($allocation);
        $this->entityManager->flush();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('expirou');
        $this->manager->open($this->driver, $this->vehicle);
    }

    public function testCnhCategoryAndDateBlockOpening(): void
    {
        $at = new \DateTimeImmutable('2026-12-29 01:40:59 UTC');
        $this->grants->grant($this->author, $this->home, 'driver_create', 'education', 'driver', $this->author, new \DateTimeImmutable('2020-01-01 UTC'));
        $this->driver->setCnhCategory('B');
        $this->entityManager->flush();
        try {
            $this->manager->open($this->driver, $this->vehicle, $at);
            self::fail('Categoria incompatível deveria falhar.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('categoria', mb_strtolower($exception->getMessage()));
        }
        $this->driver->setCnhCategory('D');
        $this->driver->setCnhExpiryDate(new \DateTimeImmutable('2026-12-27 UTC'));
        $this->entityManager->flush();
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('CNH está vencida');
        $this->manager->open($this->driver, $this->vehicle, $at);
    }

    public function testCnhExpiresAfterEndOfOperationalDateInSaoPaulo(): void
    {
        $this->grants->grant($this->author, $this->home, 'driver_create', 'education', 'driver', $this->author, new \DateTimeImmutable('2020-01-01 UTC'));
        $this->driver->setCnhExpiryDate(new \DateTimeImmutable('2026-12-28 UTC'));
        $this->entityManager->flush();

        [$organization] = $this->manager->assertEligible($this->driver, $this->vehicle, new \DateTimeImmutable('2026-12-29 01:40:59 UTC'));
        self::assertSame($this->home->getId(), $organization->getId());

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('CNH está vencida');
        $this->manager->open($this->driver, $this->vehicle, new \DateTimeImmutable('2026-12-29 03:00:00 UTC'));
    }

    public function testDriverAndVehicleActiveSessionConflicts(): void
    {
        $this->grants->grant($this->author, $this->home, 'driver_create', 'education', 'driver', $this->author);
        $session = $this->manager->open($this->driver, $this->vehicle);
        try {
            $this->manager->open($this->driver, $this->createVehicle());
            self::fail('Motorista ativo deveria falhar.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('Motorista', $exception->getMessage());
        }
        $other = $this->createDriver();
        try {
            $this->manager->open($other, $this->vehicle);
            self::fail('Veículo ativo deveria falhar.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('Veículo', $exception->getMessage());
        }
        self::assertTrue($session->isActive());
    }

    private function createVehicle(): Vehicle
    {
        $vehicle = new Vehicle();
        $vehicle->setPlate('OPS'.strtoupper(bin2hex(random_bytes(3))));
        $vehicle->setModel('Segundo veículo');
        $vehicle->setCapacity(8);
        $vehicle->setRequiredCnhCategory('B');
        $this->entityManager->persist($vehicle);
        $this->entityManager->flush();

        return $vehicle;
    }

    private function createDriver(): Driver
    {
        $driver = new Driver();
        $driver->setFullName('Segundo motorista');
        $driver->setCpf(str_pad((string) random_int(0, 99_999_999_999), 11, '0', \STR_PAD_LEFT));
        $driver->setCnh('CNH-'.bin2hex(random_bytes(4)));
        $driver->setCnhExpiryDate(new \DateTimeImmutable('2035-12-31'));
        $driver->setCnhCategory('B');
        $driver->setAdministrativeModule('education');
        $this->entityManager->persist($driver);
        $this->entityManager->flush();
        self::getContainer()->get(DriverOrganizationManager::class)->assign($driver, $this->home, $this->author);
        $this->entityManager->flush();

        return $driver;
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
