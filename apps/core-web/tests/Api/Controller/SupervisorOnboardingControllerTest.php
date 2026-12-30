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
use App\Entity\Operations\DriverSession;
use App\Entity\Operations\DriverVehicleChecklist;
use App\Entity\Operations\Supervisor;
use App\Entity\Operations\SupervisorRegistrationRequest;
use App\Entity\Operations\TransportOperator;
use App\Entity\Operations\Vehicle;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\AuthorizationGrantManager;
use App\Service\OrganizationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class SupervisorOnboardingControllerTest extends WebTestCase
{
    private const SUPERVISOR_ORIGIN = 'http://localhost:4403';
    private const MANAGER_ORIGIN = 'http://localhost:4405';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testManagerRegistrationRequiresAdministrativeApproval(): void
    {
        $username = 'gestor_'.bin2hex(random_bytes(4));
        $password = 'gestor-teste-123';
        $registration = [
            'fullName' => 'Gestor de teste',
            'cpf' => '901'.str_pad((string) random_int(0, 99999999), 8, '0', \STR_PAD_LEFT),
            'phone' => '(83) 90000-0000',
            'email' => $username.'@example.test',
            'username' => $username,
            'password' => $password,
        ];
        $this->jsonRequest('POST', '/api/v1/supervisor/registrations', $registration, self::MANAGER_ORIGIN);
        self::assertResponseStatusCodeSame(422);

        $this->jsonRequest('POST', '/api/v1/supervisor/registrations', $registration + [
            'jobTitle' => 'Coordenador de transporte',
        ], self::MANAGER_ORIGIN);
        self::assertResponseStatusCodeSame(202);

        $credentials = ['identifier' => $username, 'password' => $password];
        $this->jsonRequest('POST', '/api/v1/supervisor/auth/login', $credentials, self::MANAGER_ORIGIN);
        self::assertResponseStatusCodeSame(401);

        $admin = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $admin);
        $this->client->loginUser($admin);
        $legacy = $this->client->request('GET', '/pt_BR/admin/supervisor-registrations');
        self::assertStringNotContainsString($username, $legacy->text());

        $page = '/pt_BR/admin/supervisor-registrations/gestor';
        $management = $this->client->click($legacy->filter('#admin-management-menu')->link());
        $accessRequests = $this->client->click($management->filter('a.hub-card-link[href="/pt_BR/admin/gestao/solicitacoes-de-acesso"]')->link());
        $requests = $this->client->click($accessRequests->filter('a.hub-card-link[href="'.$page.'"]')->link());
        $row = $requests->filter('tbody tr')->reduce(
            static fn ($row) => str_contains($row->text(), $username),
        );
        self::assertCount(1, $row);
        self::assertStringContainsString('Coordenador de transporte', $row->text());
        $this->client->submit($row->selectButton('Aprovar')->form());
        self::assertResponseRedirects('/pt_BR/admin/base-operacional/gestores', 303);

        $this->jsonRequest('POST', '/api/v1/supervisor/auth/login', $credentials, self::MANAGER_ORIGIN);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->responsePayload()['supervisor']['isManager']);

        $this->jsonRequest('POST', '/api/v1/supervisor/auth/login', $credentials);
        self::assertResponseStatusCodeSame(401);
    }

    public function testSupervisorRegistrationRequiresApprovalBeforeCreatingDrivers(): void
    {
        $username = 'supervisor_'.bin2hex(random_bytes(4));
        $password = 'senha-supervisor-123';
        $registrationPayload = [
            'fullName' => 'Supervisor de Teste',
            'cpf' => '900'.str_pad((string) random_int(0, 99999999), 8, '0', \STR_PAD_LEFT),
            'phone' => '(83) 90000-0000',
            'email' => $username.'@teste.local',
            'username' => $username,
            'password' => $password,
        ];

        $this->jsonRequest('POST', '/api/v1/supervisor/registrations', $registrationPayload);
        self::assertResponseStatusCodeSame(202);

        $registration = $this->entityManager->getRepository(SupervisorRegistrationRequest::class)->findOneBy([
            'username' => $username,
        ]);
        self::assertInstanceOf(SupervisorRegistrationRequest::class, $registration);
        $registrationId = $registration->getId();
        self::assertSame(SupervisorRegistrationRequest::STATUS_PENDING, $registration->getStatus());
        self::assertNotSame($password, $registration->getPasswordHash());

        $this->jsonRequest('POST', '/api/v1/supervisor/auth/login', [
            'identifier' => $username,
            'password' => $password,
        ]);
        self::assertResponseStatusCodeSame(401);

        $this->client->request('POST', '/api/v1/supervisor/drivers', server: [
            'HTTP_ORIGIN' => self::SUPERVISOR_ORIGIN,
            'CONTENT_TYPE' => 'application/json',
        ], content: '{}');
        self::assertResponseStatusCodeSame(401);
        $this->client->request('GET', '/api/v1/supervisor/drivers', server: [
            'HTTP_ORIGIN' => self::SUPERVISOR_ORIGIN,
        ]);
        self::assertResponseStatusCodeSame(401);
        $this->client->request('GET', '/api/v1/supervisor/vehicles', server: [
            'HTTP_ORIGIN' => self::SUPERVISOR_ORIGIN,
        ]);
        self::assertResponseStatusCodeSame(401);

        /** @var UserRepository $users */
        $users = static::getContainer()->get(UserRepository::class);
        $admin = $users->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $admin);
        $this->client->loginUser($admin);

        $dashboard = $this->client->request('GET', '/pt_BR/admin/dashboard');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h2', 'Solicitações de gestores');
        self::assertSelectorTextContains('.section-heading-subtitle', 'cadastro(s) aguardando aprovacao central.');

        $management = $this->client->click($dashboard->filter('#admin-management-menu')->link());
        $accessRequests = $this->client->click($management->filter('a.hub-card-link[href="/pt_BR/admin/gestao/solicitacoes-de-acesso"]')->link());
        $crawler = $this->client->click($accessRequests->filter('a.hub-card-link[href="/pt_BR/admin/supervisor-registrations"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Solicitações de supervisores');
        $approveForm = $crawler->filter(\sprintf(
            'form[action="/pt_BR/admin/supervisor-registrations/%d/approve"]',
            $registration->getId(),
        ))->form();
        $this->client->submit($approveForm);
        self::assertResponseRedirects();

        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $registration = $entityManager->find(SupervisorRegistrationRequest::class, $registrationId);
        self::assertInstanceOf(SupervisorRegistrationRequest::class, $registration);
        $users = $this->client->getContainer()->get(UserRepository::class);
        $supervisor = $users->findOneByUsername($username);
        self::assertInstanceOf(User::class, $supervisor);
        self::assertContains(User::ROLE_SUPERVISOR, $supervisor->getRoles());
        self::assertNull($registration->getPasswordHash());

        $supervisorRecord = $entityManager->getRepository(Supervisor::class)->findOneBy([
            'cpf' => $registrationPayload['cpf'],
        ]);
        self::assertInstanceOf(Supervisor::class, $supervisorRecord);
        $supervisorRecordId = $supervisorRecord->getId();
        $supervisorUserId = $supervisor->getId();
        self::assertSame($supervisorUserId, $supervisorRecord->getUser()?->getId());
        self::assertSame($registrationPayload['fullName'], $supervisorRecord->getFullName());
        self::assertSame($registrationPayload['phone'], $supervisorRecord->getPhone());

        $this->client->request('GET', '/pt_BR/admin/base-operacional/monitores');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', $username);

        $this->jsonRequest('POST', '/api/v1/supervisor/auth/login', [
            'identifier' => $username,
            'password' => $password,
        ]);
        self::assertResponseIsSuccessful();
        $token = $this->responsePayload()['accessToken'];
        self::assertIsString($token);

        $admin = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        $supervisor = static::getContainer()->get(UserRepository::class)->findOneByUsername($username);
        self::assertInstanceOf(User::class, $admin);
        self::assertInstanceOf(User::class, $supervisor);
        $organizationManager = static::getContainer()->get(OrganizationManager::class);
        $type = $organizationManager->createType('supervisor_'.bin2hex(random_bytes(3)), 'Tipo supervisor');
        $organization = $organizationManager->create('Organização do supervisor', $type, null, $admin);
        static::getContainer()->get(AuthorizationGrantManager::class)->grant(
            $supervisor,
            $organization,
            'driver_create',
            'education',
            'driver',
            $admin,
        );

        $driverUsername = 'driver_'.bin2hex(random_bytes(4));
        $profilePhotoPath = tempnam(sys_get_temp_dir(), 'veredas-profile-');
        self::assertNotFalse($profilePhotoPath);
        $profilePhoto = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC', true);
        self::assertNotFalse($profilePhoto);
        file_put_contents($profilePhotoPath, $profilePhoto);
        try {
            $driverData = json_encode([
                'fullName' => 'Motorista de Teste',
                'cpf' => '800'.str_pad((string) random_int(0, 99999999), 8, '0', \STR_PAD_LEFT),
                'cnh' => 'CNH-'.bin2hex(random_bytes(3)),
                'cnhExpiryDate' => '2030-12-31',
                'cnhCategory' => 'D',
                'organizationId' => $organization->getId(),
                'module' => 'education',
                'username' => $driverUsername,
                'password' => 'senha-motorista-123',
                'operator' => '',
            ], \JSON_THROW_ON_ERROR);
            $this->client->request(
                'POST',
                '/api/v1/supervisor/drivers',
                parameters: ['driver' => $driverData],
                files: ['profilePhoto' => new UploadedFile($profilePhotoPath, 'perfil.png', 'image/png', null, true)],
                server: [
                    'CONTENT_TYPE' => 'multipart/form-data',
                    'HTTP_AUTHORIZATION' => 'Bearer '.$token,
                    'HTTP_ORIGIN' => self::SUPERVISOR_ORIGIN,
                ],
            );
        } finally {
            unlink($profilePhotoPath);
        }
        self::assertResponseStatusCodeSame(201);
        self::assertSame('Cadastro enviado para aprovação do gestor.', $this->responsePayload()['message']);

        $driver = $this->client->getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Driver::class)
            ->findOneBy(['username' => $driverUsername]);
        self::assertInstanceOf(Driver::class, $driver);
        self::assertSame('Pendente', $driver->getStatus());
        self::assertNotSame('senha-motorista-123', $driver->getPassword());
        $decision = '/api/v1/supervisor/drivers/management/drivers/'.$driver->getId().'/approve';
        $this->client->request('POST', $decision, server: [
            'HTTP_ORIGIN' => self::SUPERVISOR_ORIGIN,
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);
        self::assertResponseStatusCodeSame(403);

        $managerUser = new User();
        $managerUser->setUsername('gestor_'.bin2hex(random_bytes(4)));
        $managerUser->setEmail($managerUser->getUsername().'@example.com');
        $managerUser->setFullName('Gestor de teste');
        $managerUser->setPassword(password_hash('gestor-teste-123', \PASSWORD_BCRYPT));
        $managerUser->setRoles([User::ROLE_MANAGER]);
        $em = $this->client->getContainer()->get(EntityManagerInterface::class);
        $em->persist($managerUser);
        $em->flush();
        $this->client->request('POST', '/api/v1/supervisor/auth/login', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ORIGIN' => self::SUPERVISOR_ORIGIN,
        ], content: json_encode(['identifier' => $managerUser->getUsername(), 'password' => 'gestor-teste-123'], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(401);
        $this->client->request('POST', '/api/v1/supervisor/auth/login', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ORIGIN' => self::MANAGER_ORIGIN,
        ], content: json_encode(['identifier' => $managerUser->getUsername(), 'password' => 'gestor-teste-123'], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        $managerLogin = $this->responsePayload();
        self::assertTrue($managerLogin['supervisor']['isManager']);
        $this->client->request('POST', $decision, server: [
            'HTTP_ORIGIN' => self::MANAGER_ORIGIN,
            'HTTP_AUTHORIZATION' => 'Bearer '.$managerLogin['accessToken'],
        ]);
        self::assertResponseIsSuccessful();

        $this->client->request(
            'POST',
            '/api/v1/driver/auth/login',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ORIGIN' => 'http://localhost:4402',
            ],
            content: json_encode([
                'identifier' => $driverUsername,
                'password' => 'senha-motorista-123',
            ], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseIsSuccessful();
        $driverToken = $this->responsePayload()['accessToken'];
        self::assertIsString($driverToken);
        $driverSession = $this->client->getContainer()->get(EntityManagerInterface::class)
            ->getRepository(DriverSession::class)
            ->findOneBy(['tokenHash' => hash('sha256', $driverToken)]);
        self::assertInstanceOf(DriverSession::class, $driverSession);
        $driverSession->setLastSeenAt(new \DateTimeImmutable('-3 minutes'));
        $this->client->getContainer()->get(EntityManagerInterface::class)->flush();

        $driverAuthHeaders = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$driverToken,
            'HTTP_ORIGIN' => 'http://localhost:4402',
        ];
        $this->client->request('GET', '/api/v1/driver/auth/profile-photo', server: ['HTTP_ORIGIN' => 'http://localhost:4402']);
        self::assertResponseStatusCodeSame(401);
        $this->client->request('GET', '/api/v1/driver/auth/profile-photo', server: $driverAuthHeaders);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertSame($profilePhoto, $this->client->getResponse()->getContent());
        $this->client->request('GET', '/api/v1/driver/auth/session', server: $driverAuthHeaders);
        self::assertResponseIsSuccessful();
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $driverSession = $entityManager->getRepository(DriverSession::class)
            ->findOneBy(['tokenHash' => hash('sha256', $driverToken)]);
        self::assertInstanceOf(DriverSession::class, $driverSession);
        self::assertGreaterThan(
            new \DateTimeImmutable('-2 minutes'),
            $driverSession->getLastSeenAt(),
        );

        $vehiclePlate = 'SUP'.strtoupper(bin2hex(random_bytes(2)));
        $vehicle = new Vehicle();
        $vehicle->setPlate($vehiclePlate);
        $vehicle->setPrefix('SUP-TEST');
        $vehicle->setModel('Micro-onibus de teste');
        $vehicle->setCapacity(20);
        $vehicle->setAccessible(false);
        $vehicle->setOperationalStatus('Ativo');
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($vehicle);
        $entityManager->flush();

        $authHeaders = [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_ORIGIN' => self::SUPERVISOR_ORIGIN,
        ];
        $this->client->request('GET', '/api/v1/supervisor/auth/session', server: $authHeaders);
        self::assertResponseIsSuccessful();
        self::assertSame($username, $this->responsePayload()['supervisor']['username']);

        $this->client->request('GET', '/api/v1/supervisor/drivers', server: $authHeaders);
        self::assertResponseIsSuccessful();
        $listedDrivers = $this->responsePayload()['drivers'];
        self::assertIsArray($listedDrivers);
        self::assertContains($driverUsername, array_column($listedDrivers, 'username'));
        $listedDriver = current(array_filter(
            $listedDrivers,
            static fn (array $item): bool => $item['username'] === $driverUsername,
        ));
        self::assertIsArray($listedDriver);
        self::assertTrue($listedDriver['isOnline']);
        self::assertNull($listedDriver['latestChecklist']);

        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $driverSession = $entityManager->getRepository(DriverSession::class)
            ->findOneBy(['tokenHash' => hash('sha256', $driverToken)]);
        self::assertInstanceOf(DriverSession::class, $driverSession);
        $driverSession->setLastSeenAt(new \DateTimeImmutable('-3 minutes'));
        $checklist = new DriverVehicleChecklist();
        $checklist->setDriver($driverSession->getDriver());
        $checklist->setVehicle($entityManager->getRepository(Vehicle::class)->findOneBy(['plate' => $vehiclePlate]));
        $checklist->setStorageKey(bin2hex(random_bytes(16)));
        $checklist->setDeparturePhotos(['front' => 'departure-front.png']);
        $entityManager->persist($checklist);
        $entityManager->flush();
        $this->client->request('GET', '/api/v1/supervisor/drivers', server: $authHeaders);
        self::assertResponseIsSuccessful();
        $listedDrivers = $this->responsePayload()['drivers'];
        $listedDriver = current(array_filter(
            $listedDrivers,
            static fn (array $item): bool => $item['username'] === $driverUsername,
        ));
        self::assertIsArray($listedDriver);
        self::assertFalse($listedDriver['isOnline']);
        self::assertSame($vehiclePlate, $listedDriver['latestChecklist']['plate']);
        self::assertNotEmpty($listedDriver['latestChecklist']['departureAt']);
        self::assertNull($listedDriver['latestChecklist']['returnedAt']);

        $historyEndpoint = '/api/v1/supervisor/drivers/'.$listedDriver['id'].'/checklists';
        $this->client->request('GET', $historyEndpoint, server: ['HTTP_ORIGIN' => self::SUPERVISOR_ORIGIN]);
        self::assertResponseStatusCodeSame(401);
        $this->client->request('GET', $historyEndpoint, server: $authHeaders);
        self::assertResponseIsSuccessful();
        $history = $this->responsePayload();
        self::assertSame(1, $history['totalPickups']);
        self::assertCount(1, $history['checklists']);
        self::assertSame($vehiclePlate, $history['checklists'][0]['plate']);
        self::assertNull($history['checklists'][0]['returnedAt']);
        self::assertNull($history['nextBefore']);
        self::assertSame(['front'], $history['checklists'][0]['departurePhotos']);
        self::assertSame([], $history['checklists'][0]['returnPhotos']);
        $this->client->request('GET', $historyEndpoint.'?before='.$history['checklists'][0]['id'], server: $authHeaders);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->responsePayload()['checklists']);
        self::assertSame(1, $this->responsePayload()['totalPickups']);

        $gpsEndpoint = '/api/v1/supervisor/drivers/'.$listedDriver['id'].'/location';
        $driverGpsEndpoint = '/api/v1/driver/checklists/'.$history['checklists'][0]['id'].'/location';
        $this->client->request('GET', $gpsEndpoint, server: ['HTTP_ORIGIN' => self::SUPERVISOR_ORIGIN]);
        self::assertResponseStatusCodeSame(401);
        $this->client->request('GET', $gpsEndpoint, server: $authHeaders);
        self::assertResponseStatusCodeSame(403);

        $manager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $operator = new TransportOperator();
        $operator->setCompanyName('Operador GPS de teste');
        $operator->setCnpj('00'.random_int(100000000000, 999999999999));
        $manager->persist($operator);
        $user = $manager->getRepository(User::class)->findOneBy(['username' => $username]);
        $manager->getRepository(Supervisor::class)->findOneBy(['user' => $user])->setOperator($operator);
        $manager->getRepository(Vehicle::class)->findOneBy(['plate' => $vehiclePlate])->setOperator($operator);
        $manager->flush();

        $this->client->request('PUT', $driverGpsEndpoint, server: $driverAuthHeaders, content: '{"latitude":-6.8,"longitude":-38.4,"accuracy":19,"heading":360}');
        self::assertResponseStatusCodeSame(422);
        $this->client->request('PUT', $driverGpsEndpoint, server: $driverAuthHeaders, content: '{"latitude":-6.8,"longitude":-38.4,"accuracy":19,"heading":0}');
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', $gpsEndpoint, server: $authHeaders);
        self::assertResponseIsSuccessful();
        self::assertSame(-6.8, $this->responsePayload()['location']['latitude']);
        self::assertSame(0, $this->responsePayload()['location']['heading']);
        self::assertSame($vehiclePlate, $this->responsePayload()['location']['plate']);
        self::assertFalse($this->responsePayload()['location']['stale']);
        $this->client->request('DELETE', $driverGpsEndpoint, server: $driverAuthHeaders);
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', $gpsEndpoint, server: $authHeaders);
        self::assertResponseIsSuccessful();
        self::assertNull($this->responsePayload()['location']);
        self::assertSame('paused', $this->responsePayload()['alert']);

        $this->client->request('GET', '/api/v1/supervisor/drivers', server: $authHeaders);
        self::assertResponseIsSuccessful();
        $driversByUsername = array_column($this->responsePayload()['drivers'], null, 'username');
        self::assertSame('paused', $driversByUsername[$driverUsername]['gpsAlert']);

        $photoEndpoint = $historyEndpoint.'/'.$history['checklists'][0]['id'].'/photos/departure/front';
        $this->client->request('GET', $photoEndpoint, server: ['HTTP_ORIGIN' => self::SUPERVISOR_ORIGIN]);
        self::assertResponseStatusCodeSame(401);
        $directory = static::getContainer()->getParameter('app.driver_checklist_upload_dir').'/'.$checklist->getStorageKey();
        $path = $directory.'/departure-front.png';
        $photo = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aDhQAAAAASUVORK5CYII=', true);
        mkdir($directory, 0o700, true);
        try {
            file_put_contents($path, $photo);
            $this->client->request('GET', $photoEndpoint, server: $authHeaders);
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'image/png');
            self::assertResponseHeaderSame('Access-Control-Allow-Origin', self::SUPERVISOR_ORIGIN);
            self::assertSame($photo, $this->client->getInternalResponse()->getContent());

            $wrongDriverEndpoint = str_replace('/drivers/'.$listedDriver['id'].'/', '/drivers/'.($listedDriver['id'] + 1).'/', $photoEndpoint);
            $this->client->request('GET', $wrongDriverEndpoint, server: $authHeaders);
            self::assertResponseStatusCodeSame(404);
        } finally {
            unlink($path);
            rmdir($directory);
        }

        $this->client->request('GET', '/api/v1/supervisor/vehicles', server: $authHeaders);
        self::assertResponseIsSuccessful();
        $listedVehicles = $this->responsePayload()['vehicles'];
        self::assertIsArray($listedVehicles);
        self::assertContains($vehiclePlate, array_column($listedVehicles, 'plate'));

        $driverEndpoint = '/api/v1/supervisor/drivers/'.$listedDriver['id'];
        $this->client->request('GET', $driverEndpoint, server: ['HTTP_ORIGIN' => self::SUPERVISOR_ORIGIN]);
        self::assertResponseStatusCodeSame(401);
        $this->client->request('GET', $driverEndpoint, server: $authHeaders);
        self::assertResponseIsSuccessful();
        $profile = $this->responsePayload()['driver'];
        self::assertArrayNotHasKey('password', $profile);
        self::assertArrayNotHasKey('passwordHash', $profile);

        $profile['fullName'] = 'Motorista com cadastro atualizado';
        $this->client->request('PUT', $driverEndpoint, server: $authHeaders + ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($profile, \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/v1/driver/auth/session', server: $driverAuthHeaders);
        self::assertResponseIsSuccessful();

        $profile['password'] = 'nova-senha-de-teste';
        $this->client->request('PUT', $driverEndpoint, server: $authHeaders + ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($profile, \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/v1/driver/auth/session', server: $driverAuthHeaders);
        self::assertResponseStatusCodeSame(401);

        $loginHeaders = ['CONTENT_TYPE' => 'application/json', 'HTTP_ORIGIN' => 'http://localhost:4402'];
        $this->client->request('POST', '/api/v1/driver/auth/login', server: $loginHeaders,
            content: json_encode(['identifier' => $driverUsername, 'password' => 'senha-motorista-123'], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(401);
        $this->client->request('POST', '/api/v1/driver/auth/login', server: $loginHeaders,
            content: json_encode(['identifier' => $driverUsername, 'password' => $profile['password']], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        self::assertSame($profile['fullName'], $this->responsePayload()['driver']['fullName']);

        $managementHeaders = [
            'HTTP_ORIGIN' => self::MANAGER_ORIGIN,
            'HTTP_AUTHORIZATION' => 'Bearer '.$managerLogin['accessToken'],
        ];
        $removal = str_replace('/approve', '/remove', $decision);
        $this->client->request('POST', $removal, server: $managementHeaders);
        self::assertResponseStatusCodeSame(409);

        $newInvite = $registrationPayload;
        $newInvite['username'] = 'convite_'.bin2hex(random_bytes(4));
        $newInvite['email'] = $newInvite['username'].'@example.com';
        $newInvite['cpf'] = '000'.random_int(10000000, 99999999);
        $this->client->request('POST', '/api/v1/supervisor/registrations', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ORIGIN' => self::SUPERVISOR_ORIGIN,
        ], content: json_encode($newInvite, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(202);
        $management = '/api/v1/supervisor/drivers/management';
        $this->client->request('GET', $management, server: $managementHeaders);
        self::assertResponseIsSuccessful();
        $invites = array_column($this->responsePayload()['invites'], null, 'username');
        $this->client->request('POST', $management.'/invites/'.$invites[$newInvite['username']]['id'].'/approve', server: $managementHeaders);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', $management, server: $managementHeaders);
        self::assertResponseIsSuccessful();
        $supervisors = array_column($this->responsePayload()['supervisors'], null, 'username');
        $this->client->request('POST', $management.'/supervisors/'.$supervisors[$newInvite['username']]['id'].'/remove', server: $managementHeaders);
        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/api/v1/supervisor/auth/logout', server: $authHeaders);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/v1/supervisor/vehicles', server: $authHeaders);
        self::assertResponseStatusCodeSame(401);
        $this->client->request(
            'POST',
            '/api/v1/supervisor/drivers',
            server: $authHeaders + ['CONTENT_TYPE' => 'application/json'],
            content: '{}',
        );
        self::assertResponseStatusCodeSame(401);

        $crawler = $this->client->request(
            'GET',
            \sprintf('/pt_BR/admin/base-operacional/monitores/%d/edit', $supervisorRecordId),
        );
        $inactivateForm = $crawler->filter(\sprintf(
            'form[action="/pt_BR/admin/base-operacional/monitores/%d/inactivate"]',
            $supervisorRecordId,
        ))->form();
        $this->client->submit($inactivateForm);
        self::assertResponseRedirects('/pt_BR/admin/base-operacional/monitores', 303);

        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $supervisorRecord = $entityManager->find(Supervisor::class, $supervisorRecordId);
        $supervisor = $entityManager->find(User::class, $supervisorUserId);
        self::assertInstanceOf(Supervisor::class, $supervisorRecord);
        self::assertInstanceOf(User::class, $supervisor);
        self::assertFalse($supervisorRecord->isActive());
        self::assertFalse($supervisor->isActive());
    }

    public function testSupervisorRegistrationRejectsForeignOriginAndInvalidData(): void
    {
        $this->client->request(
            'POST',
            '/api/v1/supervisor/registrations',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ORIGIN' => 'https://example.invalid',
            ],
            content: json_encode([], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseStatusCodeSame(403);

        $this->jsonRequest('POST', '/api/v1/supervisor/registrations', [
            'fullName' => 'Teste',
            'cpf' => '123',
            'phone' => '123',
            'email' => 'invalido',
            'username' => 'ab',
            'password' => '123',
        ]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testCentralCanRejectSupervisorRegistration(): void
    {
        $username = 'supervisor_rejeitado_'.bin2hex(random_bytes(4));
        $this->jsonRequest('POST', '/api/v1/supervisor/registrations', [
            'fullName' => 'Supervisor Rejeitado',
            'cpf' => '700'.str_pad((string) random_int(0, 99999999), 8, '0', \STR_PAD_LEFT),
            'phone' => '(83) 90000-0001',
            'email' => $username.'@teste.local',
            'username' => $username,
            'password' => 'senha-supervisor-123',
        ]);
        self::assertResponseStatusCodeSame(202);

        $registration = $this->entityManager->getRepository(SupervisorRegistrationRequest::class)->findOneBy([
            'username' => $username,
        ]);
        self::assertInstanceOf(SupervisorRegistrationRequest::class, $registration);
        $registrationId = $registration->getId();

        /** @var UserRepository $users */
        $users = $this->client->getContainer()->get(UserRepository::class);
        $admin = $users->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $admin);
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', '/pt_BR/admin/supervisor-registrations');
        $rejectForm = $crawler->filter(\sprintf(
            'form[action="/pt_BR/admin/supervisor-registrations/%d/reject"]',
            $registration->getId(),
        ))->form();
        $this->client->submit($rejectForm);
        self::assertResponseRedirects();

        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $registration = $entityManager->find(SupervisorRegistrationRequest::class, $registrationId);
        self::assertInstanceOf(SupervisorRegistrationRequest::class, $registration);
        self::assertSame(SupervisorRegistrationRequest::STATUS_REJECTED, $registration->getStatus());
        self::assertNull($registration->getPasswordHash());
        $users = $this->client->getContainer()->get(UserRepository::class);
        self::assertNull($users->findOneByUsername($username));
    }

    /**
     * @param array<string, string> $payload
     */
    private function jsonRequest(string $method, string $uri, array $payload, string $origin = self::SUPERVISOR_ORIGIN): void
    {
        $this->client->request(
            $method,
            $uri,
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ORIGIN' => $origin,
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
