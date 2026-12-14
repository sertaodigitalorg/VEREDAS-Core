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
use App\Entity\Operations\DriverVehicleChecklist;
use App\Entity\Operations\OperationalDriverSession;
use App\Entity\Operations\Vehicle;
use App\Entity\Organization\AuthorizationGrant;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\AuthorizationGrantManager;
use App\Service\DriverOrganizationManager;
use App\Service\OrganizationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class DriverAuthControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private string $uploadDirectory;
    private array $checklistStorageKeys = [];
    private ClockInterface $originalClock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalClock = Clock::get();
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->uploadDirectory = static::getContainer()->getParameter('app.driver_checklist_upload_dir');
    }

    protected function tearDown(): void
    {
        foreach ($this->checklistStorageKeys as $storageKey) {
            $directory = $this->uploadDirectory.\DIRECTORY_SEPARATOR.$storageKey;
            foreach (glob($directory.\DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }

        Clock::set($this->originalClock);
        parent::tearDown();
    }

    public function testDriverCanLoginWithCpfAndLogout(): void
    {
        $driver = $this->createDriver('123.456.789-01');

        $this->jsonRequest('POST', '/api/v1/driver/auth/login', [
            'identifier' => '123.456.789-01',
            'password' => 'senha-segura-123',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('http://localhost:4402', $this->client->getResponse()->headers->get('Access-Control-Allow-Origin'));

        $payload = $this->responsePayload();
        $token = $payload['accessToken'];
        self::assertSame($driver->getUsername(), $payload['driver']['username']);

        $this->client->request('GET', '/api/v1/driver/auth/session', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_ORIGIN' => 'http://localhost:4402',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame($driver->getFullName(), $this->responsePayload()['driver']['fullName']);

        $this->client->request('POST', '/api/v1/driver/auth/logout', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_ORIGIN' => 'http://localhost:4402',
        ]);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/v1/driver/auth/session', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_ORIGIN' => 'http://localhost:4402',
        ]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testDriverCanLoginWithUsername(): void
    {
        $driver = $this->createDriver();

        $this->jsonRequest('POST', '/api/v1/driver/auth/login', [
            'identifier' => $driver->getUsername(),
            'password' => 'senha-segura-123',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame($driver->getUsername(), $this->responsePayload()['driver']['username']);
    }

    public function testVehicleListRequiresSessionAndIncludesAllVehiclesWithAvailability(): void
    {
        $availableVehicle = $this->createVehicle('Ativo', true);
        $inactiveVehicle = $this->createVehicle('Ativo', false);
        $maintenanceVehicle = $this->createVehicle('Em manutencao', true);

        $this->client->request('GET', '/api/v1/driver/auth/vehicles', server: [
            'HTTP_ORIGIN' => 'http://localhost:4402',
        ]);
        self::assertResponseStatusCodeSame(401);

        $driver = $this->createDriver();
        $this->jsonRequest('POST', '/api/v1/driver/auth/login', [
            'identifier' => $driver->getUsername(),
            'password' => 'senha-segura-123',
        ]);
        $token = $this->responsePayload()['accessToken'];

        $this->client->request('GET', '/api/v1/driver/auth/vehicles', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_ORIGIN' => 'http://localhost:4402',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('http://localhost:4402', $this->client->getResponse()->headers->get('Access-Control-Allow-Origin'));
        $vehicles = $this->responsePayload()['vehicles'];
        self::assertCount(3, $vehicles);
        $vehiclesByPlate = array_column($vehicles, null, 'plate');
        self::assertSame($availableVehicle->getModel(), $vehiclesByPlate[$availableVehicle->getPlate()]['model']);
        self::assertTrue($vehiclesByPlate[$availableVehicle->getPlate()]['available']);
        self::assertFalse($vehiclesByPlate[$inactiveVehicle->getPlate()]['active']);
        self::assertFalse($vehiclesByPlate[$inactiveVehicle->getPlate()]['available']);
        self::assertSame('Em manutencao', $vehiclesByPlate[$maintenanceVehicle->getPlate()]['operationalStatus']);
        self::assertFalse($vehiclesByPlate[$maintenanceVehicle->getPlate()]['available']);
    }

    public function testVehicleReservationPreventsOtherDriversAndCanBeReleasedBeforeDeparture(): void
    {
        $vehicle = $this->createVehicle('Ativo', true);
        $firstDriver = $this->createDriver();
        $secondDriver = $this->createDriver();

        $this->jsonRequest('POST', '/api/v1/driver/auth/login', [
            'identifier' => $firstDriver->getUsername(),
            'password' => 'senha-segura-123',
        ]);
        $firstServer = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->responsePayload()['accessToken'],
            'HTTP_ORIGIN' => 'http://localhost:4402',
            'CONTENT_TYPE' => 'application/json',
        ];
        $this->client->request(
            'POST',
            '/api/v1/driver/auth/vehicle',
            server: $firstServer,
            content: json_encode(['vehicleId' => $vehicle->getId()], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseIsSuccessful();

        $this->jsonRequest('POST', '/api/v1/driver/auth/login', [
            'identifier' => $secondDriver->getUsername(),
            'password' => 'senha-segura-123',
        ]);
        $secondServer = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->responsePayload()['accessToken'],
            'HTTP_ORIGIN' => 'http://localhost:4402',
            'CONTENT_TYPE' => 'application/json',
        ];
        $this->client->request('GET', '/api/v1/driver/auth/vehicles', server: $secondServer);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->responsePayload()['vehicles']);
        self::assertFalse($this->responsePayload()['vehicles'][0]['available']);

        $this->client->request(
            'POST',
            '/api/v1/driver/auth/vehicle',
            server: $secondServer,
            content: json_encode(['vehicleId' => $vehicle->getId()], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseStatusCodeSame(409);

        $this->client->request(
            'POST',
            '/api/v1/driver/auth/vehicle',
            server: $firstServer,
            content: json_encode(['vehicleId' => null], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/v1/driver/auth/vehicles', server: $secondServer);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->responsePayload()['vehicles']);
        self::assertSame($vehicle->getPlate(), $this->responsePayload()['vehicles'][0]['plate']);
        self::assertTrue($this->responsePayload()['vehicles'][0]['available']);

        $this->client->request(
            'POST',
            '/api/v1/driver/auth/vehicle',
            server: $secondServer,
            content: json_encode(['vehicleId' => $vehicle->getId()], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseIsSuccessful();
    }

    public function testDriverMustCompleteDepartureAndReturnChecklistWithKmAndPhotos(): void
    {
        $vehicle = $this->createVehicle('Ativo', true);
        $driver = $this->createDriver();
        $nextDriver = $this->createDriver();
        $driver->setCurrentVehicle($vehicle);
        $this->entityManager->flush();

        $this->jsonRequest('POST', '/api/v1/driver/auth/login', [
            'identifier' => $driver->getUsername(),
            'password' => 'senha-segura-123',
        ]);
        $token = $this->responsePayload()['accessToken'];
        $server = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_ORIGIN' => 'http://localhost:4402',
        ];

        $this->client->request('GET', '/api/v1/driver/checklists/current', server: $server);
        self::assertResponseIsSuccessful();
        self::assertNull($this->responsePayload()['checklist']);

        $this->client->request(
            'POST',
            '/api/v1/driver/checklists/departure',
            parameters: ['odometerKm' => '120'],
            server: $server,
        );
        self::assertResponseStatusCodeSame(400);

        $this->client->request(
            'POST',
            '/api/v1/driver/checklists/departure',
            parameters: ['odometerKm' => '120'],
            files: $this->uploadedPhotos(),
            server: $server,
        );
        self::assertResponseStatusCodeSame(400);
        self::assertStringContainsString('selfie', $this->responsePayload()['message']);

        $photoMetadata = array_fill_keys(
            ['trunk', 'hood', 'rightSide', 'leftSide', 'front', 'odometer'],
            ['capturedAt' => '2026-12-05T14:05:00.123Z', 'location' => null],
        );
        $photoMetadata['trunk']['location'] = ['latitude' => 10.5, 'longitude' => -20.25, 'accuracyMeters' => 8];
        $departureMetadata = $photoMetadata + ['selfie' => $photoMetadata['front']];
        Clock::set(new MockClock('2031-01-01T03:00:00+00:00'));
        $this->client->request(
            'POST',
            '/api/v1/driver/checklists/departure',
            parameters: ['odometerKm' => '120', 'photoMetadata' => json_encode($departureMetadata, \JSON_THROW_ON_ERROR)],
            files: $this->uploadedPhotos(includeSelfie: true),
            server: $server,
        );
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('CNH', $this->responsePayload()['message']);
        $this->client->request('GET', '/api/v1/driver/checklists/current', server: $server);
        self::assertResponseIsSuccessful();
        self::assertNull($this->responsePayload()['checklist']);

        Clock::set(new MockClock('2031-01-01T02:59:59+00:00'));
        $invalidMetadata = $departureMetadata;
        $invalidMetadata['trunk']['location']['latitude'] = 91;
        $this->client->request(
            'POST',
            '/api/v1/driver/checklists/departure',
            parameters: ['odometerKm' => '120', 'photoMetadata' => json_encode($invalidMetadata, \JSON_THROW_ON_ERROR)],
            files: $this->uploadedPhotos(includeSelfie: true),
            server: $server,
        );
        self::assertResponseStatusCodeSame(422);

        $this->client->request(
            'POST',
            '/api/v1/driver/checklists/departure',
            parameters: ['odometerKm' => '120', 'photoMetadata' => json_encode($departureMetadata, \JSON_THROW_ON_ERROR)],
            files: $this->uploadedPhotos(includeSelfie: true),
            server: $server,
        );
        self::assertResponseStatusCodeSame(201);
        $departurePayload = $this->responsePayload()['checklist'];
        self::assertSame(120, $departurePayload['departureOdometerKm']);

        $checklist = $this->entityManager->getRepository(DriverVehicleChecklist::class)->find($departurePayload['id']);
        self::assertInstanceOf(DriverVehicleChecklist::class, $checklist);
        $operationalSession = $checklist->getOperationalSession();
        self::assertInstanceOf(OperationalDriverSession::class, $operationalSession);
        self::assertTrue($operationalSession->isActive());
        self::assertSame($departurePayload['operationalSessionId'], $operationalSession->getId());
        $this->checklistStorageKeys[] = $checklist->getStorageKey();
        self::assertArrayHasKey('selfie', $checklist->getDeparturePhotos());
        $trunkMetadata = $checklist->getDeparturePhotoMetadata()['trunk'];
        self::assertSame($photoMetadata['trunk']['capturedAt'], $trunkMetadata['capturedAt']);
        self::assertSame($photoMetadata['trunk']['location'], $trunkMetadata['location']);
        self::assertNotNull(\DateTimeImmutable::createFromFormat(\DATE_ATOM, $trunkMetadata['receivedAt']) ?: null);
        self::assertNull($checklist->getDeparturePhotoMetadata()['hood']['location']);
        foreach ($checklist->getDeparturePhotos() as $filename) {
            self::assertFileExists(
                $this->uploadDirectory.\DIRECTORY_SEPARATOR.$checklist->getStorageKey().\DIRECTORY_SEPARATOR.$filename,
            );
        }

        $this->client->request(
            'POST',
            '/api/v1/driver/checklists/return',
            parameters: ['odometerKm' => '119'],
            server: $server,
        );
        self::assertResponseStatusCodeSame(422);

        $this->client->request(
            'POST',
            '/api/v1/driver/auth/vehicle',
            server: $server + ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['vehicleId' => null], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseStatusCodeSame(409);

        Clock::set(new MockClock('2031-01-01T03:00:00+00:00'));
        $this->client->request('GET', '/api/v1/driver/checklists/current', server: $server);
        self::assertResponseIsSuccessful();
        self::assertSame($departurePayload['id'], $this->responsePayload()['checklist']['id']);

        $this->client->request(
            'POST',
            '/api/v1/driver/checklists/return',
            parameters: ['odometerKm' => '155', 'photoMetadata' => json_encode($photoMetadata, \JSON_THROW_ON_ERROR)],
            files: $this->uploadedPhotos(),
            server: $server,
        );
        self::assertResponseIsSuccessful();
        $returnPayload = $this->responsePayload()['checklist'];
        self::assertSame(35, $returnPayload['distanceKm']);
        self::assertSame(155, $returnPayload['returnOdometerKm']);
        $storedChecklist = static::getContainer()
            ->get(EntityManagerInterface::class)
            ->getRepository(DriverVehicleChecklist::class)
            ->find($departurePayload['id']);
        self::assertInstanceOf(DriverVehicleChecklist::class, $storedChecklist);
        self::assertSame($photoMetadata['hood']['capturedAt'], $storedChecklist->getReturnPhotoMetadata()['hood']['capturedAt']);
        self::assertNull($storedChecklist->getReturnPhotoMetadata()['hood']['location']);
        $this->entityManager->refresh($operationalSession);
        self::assertFalse($operationalSession->isActive());
        self::assertNotNull($operationalSession->getEndedAt());
        $returnPhotos = $storedChecklist->getReturnPhotos();
        self::assertNotNull($returnPhotos);
        self::assertCount(6, $returnPhotos);
        foreach ($returnPhotos as $filename) {
            self::assertFileExists(
                $this->uploadDirectory.\DIRECTORY_SEPARATOR.$checklist->getStorageKey().\DIRECTORY_SEPARATOR.$filename,
            );
        }

        $this->jsonRequest('POST', '/api/v1/driver/auth/login', [
            'identifier' => $nextDriver->getUsername(),
            'password' => 'senha-segura-123',
        ]);
        $nextDriverToken = $this->responsePayload()['accessToken'];
        $this->client->request(
            'POST',
            '/api/v1/driver/auth/vehicle',
            server: [
                'HTTP_AUTHORIZATION' => 'Bearer '.$nextDriverToken,
                'HTTP_ORIGIN' => 'http://localhost:4402',
                'CONTENT_TYPE' => 'application/json',
            ],
            content: json_encode(['vehicleId' => $vehicle->getId()], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/v1/driver/checklists/current', server: $server);
        self::assertResponseIsSuccessful();
        self::assertNull($this->responsePayload()['checklist']);
    }

    public function testDriverCannotSelectVehicleRequiringIncompatibleCnhCategory(): void
    {
        $driver = $this->createDriver();
        $driver->setCnhCategory('B');
        $vehicle = $this->createVehicle('Ativo', true);
        $vehicle->setRequiredCnhCategory('D');
        $this->entityManager->flush();
        $this->jsonRequest('POST', '/api/v1/driver/auth/login', [
            'identifier' => $driver->getUsername(),
            'password' => 'senha-segura-123',
        ]);
        $token = $this->responsePayload()['accessToken'];
        $server = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_ORIGIN' => 'http://localhost:4402',
            'CONTENT_TYPE' => 'application/json',
        ];

        $this->client->request('GET', '/api/v1/driver/auth/vehicles', server: $server);
        self::assertResponseIsSuccessful();
        $listed = array_values(array_filter(
            $this->responsePayload()['vehicles'],
            static fn (array $item): bool => $item['id'] === $vehicle->getId(),
        ))[0];
        self::assertFalse($listed['compatible']);
        self::assertFalse($listed['available']);

        $this->client->request(
            'POST',
            '/api/v1/driver/auth/vehicle',
            server: $server,
            content: json_encode(['vehicleId' => $vehicle->getId()], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('categoria', mb_strtolower($this->responsePayload()['message']));
    }

    public function testRevokedHomeGrantBlocksNewAssignmentAndOperationalDeparture(): void
    {
        $driver = $this->createDriver();
        $vehicle = $this->createVehicle('Ativo', true);
        $driver->setCurrentVehicle($vehicle);
        $this->entityManager->flush();
        $grant = $this->entityManager->getRepository(AuthorizationGrant::class)->findOneBy([
            'organization' => $driver->getOrganization(),
            'action' => 'driver_create',
            'module' => 'education',
            'resource' => 'driver',
        ]);
        self::assertInstanceOf(AuthorizationGrant::class, $grant);
        $author = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $author);
        static::getContainer()->get(AuthorizationGrantManager::class)->revoke($grant, $author);

        $this->jsonRequest('POST', '/api/v1/driver/auth/login', [
            'identifier' => $driver->getUsername(),
            'password' => 'senha-segura-123',
        ]);
        $server = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->responsePayload()['accessToken'],
            'HTTP_ORIGIN' => 'http://localhost:4402',
        ];
        $this->client->request(
            'POST',
            '/api/v1/driver/auth/vehicle',
            server: $server + ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['vehicleId' => $vehicle->getId()], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('concessão', mb_strtolower($this->responsePayload()['message']));

        $metadata = array_fill_keys(
            ['trunk', 'hood', 'rightSide', 'leftSide', 'front', 'odometer'],
            ['capturedAt' => '2026-12-05T14:05:00.123Z', 'location' => null],
        );
        $metadata['selfie'] = $metadata['front'];
        $this->client->request(
            'POST',
            '/api/v1/driver/checklists/departure',
            parameters: ['odometerKm' => '120', 'photoMetadata' => json_encode($metadata, \JSON_THROW_ON_ERROR)],
            files: $this->uploadedPhotos(includeSelfie: true),
            server: $server,
        );
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('concessão', mb_strtolower($this->responsePayload()['message']));
        self::assertNull($this->entityManager->getRepository(OperationalDriverSession::class)->findOneBy(['driver' => $driver]));
    }

    public function testInvalidCredentialsAndForeignOriginAreRejected(): void
    {
        $this->createDriver();

        $this->jsonRequest('POST', '/api/v1/driver/auth/login', [
            'identifier' => 'motorista_teste',
            'password' => 'senha-incorreta',
        ]);
        self::assertResponseStatusCodeSame(401);

        $this->client->request('OPTIONS', '/api/v1/driver/auth/login', server: [
            'HTTP_ORIGIN' => 'https://example.invalid',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);
        self::assertResponseStatusCodeSame(403);
    }

    private function createDriver(?string $cpf = null): Driver
    {
        $driver = new Driver();
        $driver->setUsername('motorista_'.bin2hex(random_bytes(4)));
        $driver->setFullName('Motorista de teste');
        $driver->setCpf($cpf ?? str_pad((string) random_int(0, 99_999_999_999), 11, '0', \STR_PAD_LEFT));
        $driver->setCnh('CNH-'.bin2hex(random_bytes(3)));
        $driver->setCnhExpiryDate(new \DateTimeImmutable('2030-12-31'));
        $driver->setStatus('Ativo');

        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $driver->setPasswordHash($passwordHasher->hashPassword($driver, 'senha-segura-123'));

        $this->entityManager->persist($driver);
        $this->entityManager->flush();
        $organizations = static::getContainer()->get(OrganizationManager::class);
        $author = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $author);
        $type = $organizations->createType('driver_auth_'.bin2hex(random_bytes(3)), 'Tipo autenticação');
        $organization = $organizations->create('Organização motorista', $type, null, $author);
        static::getContainer()->get(AuthorizationGrantManager::class)->grant(
            $author,
            $organization,
            'driver_create',
            'education',
            'driver',
            $author,
        );
        $driver->setAdministrativeModule('education');
        static::getContainer()->get(DriverOrganizationManager::class)->assign($driver, $organization, $author);
        $this->entityManager->flush();

        return $driver;
    }

    private function createVehicle(string $operationalStatus, bool $isActive): Vehicle
    {
        $vehicle = new Vehicle();
        $vehicle->setPlate('TST-'.strtoupper(bin2hex(random_bytes(5))));
        $vehicle->setModel('Veiculo de teste');
        $vehicle->setCapacity(40);
        $vehicle->setAccessible(false);
        $vehicle->setOperationalStatus($operationalStatus);
        $vehicle->setIsActive($isActive);
        $this->entityManager->persist($vehicle);
        $this->entityManager->flush();

        return $vehicle;
    }

    /**
     * @return array<string, UploadedFile>
     */
    private function uploadedPhotos(bool $includeSelfie = false): array
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC',
            true,
        );
        self::assertNotFalse($png);

        $files = [];
        $names = ['trunk', 'hood', 'rightSide', 'leftSide', 'front', 'odometer'];
        if ($includeSelfie) {
            $names[] = 'selfie';
        }
        foreach ($names as $name) {
            $path = tempnam(sys_get_temp_dir(), 'veredas-checklist-');
            self::assertNotFalse($path);
            file_put_contents($path, $png);
            $files[$name] = new UploadedFile($path, $name.'.png', 'image/png', null, true);
        }

        return $files;
    }

    /**
     * @param array<string, string> $payload
     */
    private function jsonRequest(string $method, string $uri, array $payload): void
    {
        $this->client->request(
            $method,
            $uri,
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ORIGIN' => 'http://localhost:4402',
            ],
            content: json_encode($payload, \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function responsePayload(): array
    {
        $payload = json_decode($this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);

        return $payload;
    }
}
