<?php

namespace App\Tests\Api\Controller;

use App\Entity\Operations\Driver;
use App\Entity\Operations\DriverVehicleChecklist;
use App\Entity\Operations\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class DriverAuthControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private string $uploadDirectory;
    private array $checklistStorageKeys = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->uploadDirectory = static::getContainer()->getParameter('app.driver_checklist_upload_dir');
    }

    protected function tearDown(): void
    {
        foreach ($this->checklistStorageKeys as $storageKey) {
            $directory = $this->uploadDirectory.DIRECTORY_SEPARATOR.$storageKey;
            foreach (glob($directory.DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }

        parent::tearDown();
    }

    public function testDriverCanLoginWithCpfAndLogout(): void
    {
        $driver = $this->createDriver();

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

    public function testVehicleListRequiresSessionAndIncludesOnlyOperationalVehicles(): void
    {
        $availableVehicle = $this->createVehicle('Ativo', true);
        $this->createVehicle('Ativo', false);
        $this->createVehicle('Em manutencao', true);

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
        self::assertCount(1, $vehicles);
        self::assertSame($availableVehicle->getPlate(), $vehicles[0]['plate']);
        self::assertSame($availableVehicle->getModel(), $vehicles[0]['model']);
    }

    public function testDriverMustCompleteDepartureAndReturnChecklistWithKmAndPhotos(): void
    {
        $vehicle = $this->createVehicle('Ativo', true);
        $driver = $this->createDriver();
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
        self::assertResponseStatusCodeSame(201);
        $departurePayload = $this->responsePayload()['checklist'];
        self::assertSame(120, $departurePayload['departureOdometerKm']);

        $checklist = $this->entityManager->getRepository(DriverVehicleChecklist::class)->find($departurePayload['id']);
        self::assertInstanceOf(DriverVehicleChecklist::class, $checklist);
        $this->checklistStorageKeys[] = $checklist->getStorageKey();
        foreach ($checklist->getDeparturePhotos() as $filename) {
            self::assertFileExists(
                $this->uploadDirectory.DIRECTORY_SEPARATOR.$checklist->getStorageKey().DIRECTORY_SEPARATOR.$filename,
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
            content: json_encode(['vehicleId' => null], JSON_THROW_ON_ERROR),
        );
        self::assertResponseStatusCodeSame(409);

        $this->client->request(
            'POST',
            '/api/v1/driver/checklists/return',
            parameters: ['odometerKm' => '155'],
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
        $returnPhotos = $storedChecklist->getReturnPhotos();
        self::assertNotNull($returnPhotos);
        self::assertCount(6, $returnPhotos);
        foreach ($returnPhotos as $filename) {
            self::assertFileExists(
                $this->uploadDirectory.DIRECTORY_SEPARATOR.$checklist->getStorageKey().DIRECTORY_SEPARATOR.$filename,
            );
        }

        $this->client->request('GET', '/api/v1/driver/checklists/current', server: $server);
        self::assertResponseIsSuccessful();
        self::assertNull($this->responsePayload()['checklist']);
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

    private function createDriver(): Driver
    {
        $driver = new Driver();
        $driver->setUsername('motorista_'.bin2hex(random_bytes(4)));
        $driver->setFullName('Motorista de teste');
        $driver->setCpf('123.456.789-01');
        $driver->setCnh('CNH-'.bin2hex(random_bytes(3)));
        $driver->setCnhExpiryDate(new \DateTimeImmutable('2030-12-31'));
        $driver->setStatus('Ativo');

        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $driver->setPasswordHash($passwordHasher->hashPassword($driver, 'senha-segura-123'));

        $this->entityManager->persist($driver);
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
    private function uploadedPhotos(): array
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC',
            true,
        );
        self::assertNotFalse($png);

        $files = [];
        foreach (['trunk', 'hood', 'rightSide', 'leftSide', 'front', 'odometer'] as $name) {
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
            content: json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function responsePayload(): array
    {
        $payload = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);

        return $payload;
    }
}
