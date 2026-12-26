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
use App\Entity\Operations\DriverOrganizationPeriod;
use App\Entity\Operations\SupervisorSession;
use App\Entity\Organization\AuthorizationGrant;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\AuthorizationGrantManager;
use App\Service\DriverOrganizationManager;
use App\Service\OrganizationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DriverOrganizationAuthorizationTest extends WebTestCase
{
    private const ORIGIN = 'http://localhost:4403';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private User $actor;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->actor = $this->user('supervisor.driver_'.bin2hex(random_bytes(3)), User::ROLE_SUPERVISOR);
        $this->token = hash('sha256', random_bytes(32));
        $session = new SupervisorSession();
        $session->setSupervisor($this->actor);
        $session->setTokenHash(hash('sha256', $this->token));
        $session->setExpiresAt(new \DateTimeImmutable('+1 hour'));
        $this->entityManager->persist($session);
        $this->entityManager->flush();
    }

    public function testSupervisorDriverCreationUsesOneExactActiveGrant(): void
    {
        $admin = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $admin);
        $organizations = static::getContainer()->get(OrganizationManager::class);
        $type = $organizations->createType('driver_api_'.bin2hex(random_bytes(3)), 'Tipo API');
        $health = $organizations->create('Saúde motorista', $type, null, $admin);
        $education = $organizations->create('Educação motorista', $type, null, $admin);
        $other = $organizations->create('Outro órgão', $type, null, $admin);
        $revoked = $organizations->create('Órgão revogado', $type, null, $admin);
        $expired = $organizations->create('Órgão expirado', $type, null, $admin);

        $base = $this->payload($health, 'health');
        $this->requestDriver($base);
        self::assertResponseStatusCodeSame(403);

        $actor = $this->managed($this->actor);
        $admin = $this->managed($admin);
        $health = $this->managed($health);
        $education = $this->managed($education);
        $other = $this->managed($other);
        $revoked = $this->managed($revoked);
        $expired = $this->managed($expired);
        $grants = static::getContainer()->get(AuthorizationGrantManager::class);
        $grants->grant($actor, $health, 'driver_create', 'health', 'driver', $admin);
        $this->requestDriver($base);
        self::assertResponseStatusCodeSame(201);
        $firstDriver = $this->entityManager->getRepository(Driver::class)->findOneBy(['username' => $base['username']]);
        self::assertInstanceOf(Driver::class, $firstDriver);
        self::assertSame('D', $firstDriver->getCnhCategory());
        self::assertSame($health->getId(), $firstDriver->getOrganization()?->getId());

        $periods = $this->entityManager->getRepository(DriverOrganizationPeriod::class)->findBy(['driver' => $firstDriver]);
        self::assertCount(1, $periods);
        self::assertSame($this->actor->getId(), $periods[0]->getChangedBy()->getId());
        self::assertNull($periods[0]->getValidUntil());

        $this->requestDriver($this->payload($education, 'health'));
        self::assertResponseStatusCodeSame(403);
        $actor = $this->managed($actor);
        $admin = $this->managed($admin);
        $education = $this->managed($education);
        $grants = static::getContainer()->get(AuthorizationGrantManager::class);
        $grants->grant($actor, $education, 'driver_create', 'education', 'driver', $admin);
        $this->requestDriver($this->payload($education, 'education'));
        self::assertResponseStatusCodeSame(201);

        $this->requestDriver($this->payload($other, 'education'));
        self::assertResponseStatusCodeSame(403);

        $actor = $this->managed($actor);
        $admin = $this->managed($admin);
        $revoked = $this->managed($revoked);
        $grants = static::getContainer()->get(AuthorizationGrantManager::class);
        $revokedGrant = $grants->grant($actor, $revoked, 'driver_create', 'health', 'driver', $admin);
        $grants->revoke($revokedGrant, $admin);
        $this->requestDriver($this->payload($revoked, 'health'));
        self::assertResponseStatusCodeSame(403);

        $actor = $this->managed($actor);
        $admin = $this->managed($admin);
        $expired = $this->managed($expired);
        $expiredGrant = new AuthorizationGrant(
            $actor,
            $expired,
            'driver_create',
            'health',
            'driver',
            $admin,
            new \DateTimeImmutable('-2 minutes'),
            new \DateTimeImmutable('-1 minute'),
        );
        $this->entityManager->persist($expiredGrant);
        $this->entityManager->flush();
        $this->requestDriver($this->payload($expired, 'health'));
        self::assertResponseStatusCodeSame(403);
    }

    public function testAllocationHistoryIsAtomicAndCpfCnhDuplicatesAreRejected(): void
    {
        $admin = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $admin);
        $organizations = static::getContainer()->get(OrganizationManager::class);
        $type = $organizations->createType('driver_history_'.bin2hex(random_bytes(3)), 'Tipo histórico');
        $health = $organizations->create('Saúde histórica', $type, null, $admin);
        $education = $organizations->create('Educação histórica', $type, null, $admin);
        $grants = static::getContainer()->get(AuthorizationGrantManager::class);
        $grants->grant($this->actor, $health, 'driver_create', 'health', 'driver', $admin);

        $payload = $this->payload($health, 'health');
        $this->requestDriver($payload);
        self::assertResponseStatusCodeSame(201);
        $driver = $this->entityManager->getRepository(Driver::class)->findOneBy(['username' => $payload['username']]);
        self::assertInstanceOf(Driver::class, $driver);

        $driver = $this->managed($driver);
        $education = $this->managed($education);
        $admin = $this->managed($admin);
        $allocation = static::getContainer()->get(DriverOrganizationManager::class);
        $allocation->assign($driver, $education, $admin);
        $this->entityManager->flush();
        $this->entityManager->refresh($driver);
        $periods = $this->entityManager->getRepository(DriverOrganizationPeriod::class)->findBy(['driver' => $driver], ['id' => 'ASC']);
        self::assertCount(2, $periods);
        self::assertSame($health->getId(), $periods[0]->getOrganization()->getId());
        self::assertSame($education->getId(), $periods[1]->getOrganization()->getId());
        self::assertSame($periods[0]->getValidUntil(), $periods[1]->getValidFrom());
        self::assertSame($admin->getId(), $periods[1]->getChangedBy()->getId());

        $duplicate = $this->payload($health, 'health');
        $duplicate['cpf'] = $payload['cpf'];
        $duplicate['cnh'] = $payload['cnh'];
        $this->requestDriver($duplicate);
        self::assertResponseStatusCodeSame(409);
    }

    public function testCnhCategoriesRepresentConservativeVehicleCompatibility(): void
    {
        $driver = new Driver();
        $driver->setCnhCategory('D');
        self::assertTrue($driver->canDriveCategory('B'));
        self::assertTrue($driver->canDriveCategory('C'));
        self::assertTrue($driver->canDriveCategory('D'));
        self::assertFalse($driver->canDriveCategory('A'));
        self::assertFalse($driver->canDriveCategory('E'));

        $driver->setCnhCategory('AD');
        self::assertTrue($driver->canDriveCategory('A'));
        self::assertTrue($driver->canDriveCategory('D'));
        self::assertFalse($driver->canDriveCategory('E'));
    }

    /** @param array<string, mixed> $payload */
    private function requestDriver(array $payload): void
    {
        $this->client->request(
            'POST',
            '/api/v1/supervisor/drivers',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ORIGIN' => self::ORIGIN,
                'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
            ],
            content: json_encode($payload, \JSON_THROW_ON_ERROR),
        );
    }

    /** @return array<string, mixed> */
    private function payload(Organization $organization, string $module): array
    {
        return [
            'fullName' => 'Motorista '.$module,
            'cpf' => str_pad((string) random_int(0, 99_999_999_999), 11, '0', \STR_PAD_LEFT),
            'cnh' => 'CNH-'.bin2hex(random_bytes(5)),
            'cnhExpiryDate' => '2035-12-31',
            'cnhCategory' => 'D',
            'organizationId' => $organization->getId(),
            'module' => $module,
            'username' => 'driver_'.bin2hex(random_bytes(5)),
            'password' => 'senha-motorista-123',
            'operator' => '',
        ];
    }

    private function user(string $username, string $role): User
    {
        $user = new User();
        $user->setFullName('Usuário '.$username);
        $user->setUsername($username);
        $user->setEmail($username.'@example.test');
        $user->setPassword(password_hash('not-used', \PASSWORD_BCRYPT));
        $user->setRoles([$role]);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    private function managed(object $entity): object
    {
        $metadata = $this->entityManager->getClassMetadata($entity::class);
        $managed = $this->entityManager->find($entity::class, $metadata->getIdentifierValues($entity));
        self::assertNotNull($managed);

        return $managed;
    }
}
