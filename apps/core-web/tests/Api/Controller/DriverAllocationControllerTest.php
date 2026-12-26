<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Api\Controller;

use App\Entity\Operations\Driver;
use App\Entity\Operations\DriverAllocation;
use App\Entity\Operations\SupervisorSession;
use App\Entity\User;
use App\Service\AuthorizationGrantManager;
use App\Service\DriverAllocationManager;
use App\Service\OrganizationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DriverAllocationControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private User $actor;
    private string $rawToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->actor = new User();
        $this->actor->setFullName('Supervisor de alocação');
        $this->actor->setUsername('allocation_supervisor_'.bin2hex(random_bytes(3)));
        $this->actor->setEmail($this->actor->getUsername().'@example.test');
        $this->actor->setPassword('not-used');
        $this->actor->setRoles([User::ROLE_SUPERVISOR]);
        $this->entityManager->persist($this->actor);
        $this->rawToken = hash('sha256', random_bytes(32));
        $session = new SupervisorSession();
        $session->setSupervisor($this->actor);
        $session->setTokenHash(hash('sha256', $this->rawToken));
        $session->setExpiresAt(new \DateTimeImmutable('+1 hour'));
        $this->entityManager->persist($session);
        $this->entityManager->flush();
    }

    public function testSupervisorApiCreatesApprovesAndRejectsAllocations(): void
    {
        $organizations = static::getContainer()->get(OrganizationManager::class);
        $type = $organizations->createType('allocation_api_'.bin2hex(random_bytes(3)), 'Tipo API');
        $source = $organizations->create('Origem API', $type, null, $this->actor);
        $destination = $organizations->create('Destino API', $type, null, $this->actor);
        $driver = new Driver();
        $driver->setFullName('Motorista API');
        $driver->setCpf(str_pad((string) random_int(0, 99_999_999_999), 11, '0', \STR_PAD_LEFT));
        $driver->setCnh('CNH-'.bin2hex(random_bytes(4)));
        $driver->setCnhExpiryDate(new \DateTimeImmutable('2035-12-31'));
        $driver->setCnhCategory('B');
        $driver->setOrganization($source);
        $this->entityManager->persist($driver);
        $this->entityManager->flush();
        $grants = static::getContainer()->get(AuthorizationGrantManager::class);
        foreach (['driver_allocation_request', 'driver_allocation_approve'] as $action) {
            $grants->grant($this->actor, $destination, $action, 'operations', 'driver', $this->actor);
        }

        $payload = [
            'destinationOrganizationId' => $destination->getId(),
            'driverId' => $driver->getId(),
            'vehicleId' => null,
            'startsAt' => '2030-06-01T08:00:00+00:00',
            'endsAt' => '2030-06-01T12:00:00+00:00',
            'reason' => 'Reforço autorizado',
        ];
        $this->request('POST', '/api/v1/supervisor/driver-allocations', $payload);
        self::assertResponseStatusCodeSame(201);
        $approvedId = $this->payload()['allocation']['id'];
        $this->request('POST', '/api/v1/supervisor/driver-allocations/'.$approvedId.'/approve');
        self::assertResponseIsSuccessful();
        self::assertSame(DriverAllocation::STATUS_APPROVED, $this->payload()['allocation']['status']);

        $payload['startsAt'] = '2030-06-02T08:00:00+00:00';
        $payload['endsAt'] = '2030-06-02T12:00:00+00:00';
        $this->request('POST', '/api/v1/supervisor/driver-allocations', $payload);
        self::assertResponseStatusCodeSame(201);
        $rejectedId = $this->payload()['allocation']['id'];
        $this->request('POST', '/api/v1/supervisor/driver-allocations/'.$rejectedId.'/reject');
        self::assertResponseIsSuccessful();
        self::assertSame(DriverAllocation::STATUS_REJECTED, $this->payload()['allocation']['status']);

        $this->client->request('GET', '/api/v1/supervisor/driver-allocations?organizationId='.$destination->getId(), server: $this->server());
        self::assertResponseIsSuccessful();
        self::assertCount(2, $this->payload()['allocations']);
        $this->client->request('GET', '/api/v1/supervisor/driver-allocations?organizationId='.$source->getId(), server: $this->server());
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminEndpointUsesScopedApprovalGrant(): void
    {
        $organizations = static::getContainer()->get(OrganizationManager::class);
        $type = $organizations->createType('allocation_admin_'.bin2hex(random_bytes(3)), 'Tipo admin');
        $source = $organizations->create('Origem admin', $type, null, $this->actor);
        $destination = $organizations->create('Destino admin', $type, null, $this->actor);
        $driver = new Driver();
        $driver->setFullName('Motorista admin');
        $driver->setCpf(str_pad((string) random_int(0, 99_999_999_999), 11, '0', \STR_PAD_LEFT));
        $driver->setCnh('CNH-'.bin2hex(random_bytes(4)));
        $driver->setCnhExpiryDate(new \DateTimeImmutable('2035-12-31'));
        $driver->setCnhCategory('B');
        $driver->setOrganization($source);
        $admin = new User();
        $admin->setFullName('Admin de alocação');
        $admin->setUsername('allocation_admin_user_'.bin2hex(random_bytes(3)));
        $admin->setEmail($admin->getUsername().'@example.test');
        $admin->setPassword('not-used');
        $admin->setRoles([User::ROLE_ADMIN]);
        $this->entityManager->persist($driver);
        $this->entityManager->persist($admin);
        $this->entityManager->flush();
        $grants = static::getContainer()->get(AuthorizationGrantManager::class);
        $grants->grant($this->actor, $destination, 'driver_allocation_request', 'operations', 'driver', $admin);
        $grants->grant($admin, $destination, 'driver_allocation_approve', 'operations', 'driver', $admin);
        $allocation = static::getContainer()->get(DriverAllocationManager::class)->request(
            $destination,
            $driver,
            null,
            new \DateTimeImmutable('2030-08-01T08:00:00+00:00'),
            new \DateTimeImmutable('2030-08-01T12:00:00+00:00'),
            'Aprovação administrativa',
            $this->actor,
        );

        $this->client->loginUser($admin);
        $this->client->request(
            'POST',
            '/pt_BR/api/v1/admin/driver-allocations/'.$allocation->getId().'/approve',
        );
        self::assertResponseIsSuccessful();
        self::assertSame(DriverAllocation::STATUS_APPROVED, $this->payload()['status']);
    }

    /** @param array<string, mixed> $payload */
    private function request(string $method, string $path, array $payload = []): void
    {
        $this->client->request(
            $method,
            $path,
            server: $this->server(),
            content: [] === $payload ? null : json_encode($payload, \JSON_THROW_ON_ERROR),
        );
    }

    /** @return array<string, mixed> */
    private function server(): array
    {
        return [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => 'http://localhost:4403',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->rawToken,
        ];
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
