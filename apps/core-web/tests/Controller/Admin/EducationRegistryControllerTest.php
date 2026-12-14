<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Controller\Admin;

use App\Entity\Education\School;
use App\Entity\Operations\Driver;
use App\Entity\Operations\Supervisor;
use App\Entity\Operations\SupervisorRegistrationRequest;
use App\Entity\Operations\TransportOperator;
use App\Entity\Operations\Vehicle;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\AuthorizationGrantManager;
use App\Service\OrganizationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class EducationRegistryControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();

        /** @var UserRepository $userRepository */
        $userRepository = $this->client->getContainer()->get(UserRepository::class);
        /** @var User $user */
        $user = $userRepository->findOneByUsername('jane_admin');
        $this->client->loginUser($user);
    }

    public function testAdminSchoolIndex(): void
    {
        $this->client->request('GET', '/pt_BR/admin/education/escolas');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h2', 'Lista paginada do cadastro');
    }

    public function testAdminCreateSchool(): void
    {
        $inepCode = 'INEP-'.mt_rand();
        $unitName = 'Escola teste '.mt_rand();

        $this->client->request('GET', '/pt_BR/admin/education/escolas/new');
        $this->client->submitForm('Salvar registro', [
            'education_entity[unitName]' => $unitName,
            'education_entity[inepCode]' => $inepCode,
            'education_entity[address]' => 'Rua das Flores, 100',
            'education_entity[network]' => 'Municipal',
            'education_entity[managerName]' => 'Maria Gestora',
            'education_entity[geoReference]' => '-7.1000,-34.9000',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/education/escolas', Response::HTTP_SEE_OTHER);

        $school = $this->findSchoolByInepCode($inepCode);

        $this->assertNotNull($school);
        $this->assertSame($unitName, $school->getUnitName());
        $this->assertTrue($school->isActive());
    }

    public function testAdminEditSchool(): void
    {
        $school = $this->createSchoolFixture();
        $newUnitName = 'Escola atualizada '.mt_rand();

        $this->client->request('GET', \sprintf('/pt_BR/admin/education/escolas/%d/edit', $school->getId()));
        $this->client->submitForm('Salvar alteracoes', [
            'education_entity[unitName]' => $newUnitName,
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/education/escolas', Response::HTTP_SEE_OTHER);

        $updatedSchool = $this->findSchoolByInepCode($school->getInepCode());

        $this->assertNotNull($updatedSchool);
        $this->assertSame($newUnitName, $updatedSchool->getUnitName());
    }

    public function testAdminInactivateSchool(): void
    {
        $school = $this->createSchoolFixture();
        $crawler = $this->client->request('GET', \sprintf('/pt_BR/admin/education/escolas/%d/edit', $school->getId()));

        $form = $crawler->filter(\sprintf('form[action="/pt_BR/admin/education/escolas/%d/inactivate"]', $school->getId()))->form();
        $this->client->submit($form);

        $this->assertResponseRedirects('/pt_BR/admin/education/escolas', Response::HTTP_SEE_OTHER);

        $inactivatedSchool = $this->findSchoolByInepCode($school->getInepCode());

        $this->assertNotNull($inactivatedSchool);
        $this->assertFalse($inactivatedSchool->isActive());
    }

    public function testAdminCreateDriver(): void
    {
        $organization = $this->grantAdminDriverCreation('education');
        $cpf = '123.456.'.mt_rand(100, 999).'-'.mt_rand(10, 99);
        $cnh = 'CNH-'.mt_rand();

        $this->client->request('GET', '/pt_BR/admin/base-operacional/motoristas');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h2', 'Lista paginada do cadastro');

        $this->client->request('GET', '/pt_BR/admin/base-operacional/motoristas/new');
        $this->assertSelectorTextContains('h1', 'Incluir novo motoristas');
        $this->client->submitForm('Salvar registro', [
            'education_entity[username]' => 'carlos_'.mt_rand(1000, 9999),
            'education_entity[fullName]' => 'Carlos Pereira',
            'education_entity[cpf]' => $cpf,
            'education_entity[cnh]' => $cnh,
            'education_entity[cnhExpiryDate]' => '2030-12-31',
            'education_entity[cnhCategory]' => 'D',
            'education_entity[organization]' => $organization->getId(),
            'education_entity[administrativeModule]' => 'education',
            'education_entity[status]' => 'Ativo',
            'education_entity[plainPassword]' => 'senha-motorista',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/base-operacional/motoristas', Response::HTTP_SEE_OTHER);

        $normalizedCpf = preg_replace('/\D+/', '', $cpf) ?? '';
        $driver = $this->getEntityManager()->getRepository(Driver::class)->findOneBy(['cpf' => $normalizedCpf]);

        $this->assertInstanceOf(Driver::class, $driver);
        $this->assertSame('Carlos Pereira', $driver->getFullName());
        $this->assertSame($cnh, $driver->getCnh());
        $this->assertSame('D', $driver->getCnhCategory());
        $this->assertSame($organization->getId(), $driver->getOrganization()?->getId());
        $this->assertNotNull($driver->getUsername());
        $this->assertNotNull($driver->getPassword());
        $this->assertNotSame('senha-motorista', $driver->getPassword());
        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = $this->client->getContainer()->get(UserPasswordHasherInterface::class);
        $this->assertTrue($passwordHasher->isPasswordValid($driver, 'senha-motorista'));
        $this->assertNull($driver->getPlainPassword());
        $this->assertNull($driver->getOperator());
        $this->assertSame('Ativo', $driver->getStatus());
        $this->assertTrue($driver->isActive());
    }

    public function testAdminCreateDriverWithoutLoginCredentials(): void
    {
        $organization = $this->grantAdminDriverCreation('health');
        $cpf = '123.456.'.mt_rand(100, 999).'-'.mt_rand(10, 99);
        $cnh = 'CNH-'.mt_rand();

        $this->client->request('GET', '/pt_BR/admin/base-operacional/motoristas/new');
        $this->client->submitForm('Salvar registro', [
            'education_entity[fullName]' => 'Motorista sem acesso',
            'education_entity[cpf]' => $cpf,
            'education_entity[cnh]' => $cnh,
            'education_entity[cnhExpiryDate]' => '2030-12-31',
            'education_entity[cnhCategory]' => 'B',
            'education_entity[organization]' => $organization->getId(),
            'education_entity[administrativeModule]' => 'health',
            'education_entity[status]' => 'Ativo',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/base-operacional/motoristas', Response::HTTP_SEE_OTHER);

        $normalizedCpf = preg_replace('/\D+/', '', $cpf) ?? '';
        $driver = $this->getEntityManager()->getRepository(Driver::class)->findOneBy(['cpf' => $normalizedCpf]);

        $this->assertInstanceOf(Driver::class, $driver);
        $this->assertNull($driver->getUsername());
        $this->assertNull($driver->getPassword());
    }

    public function testAdminCannotCreateDriverWithoutExactOrganizationGrant(): void
    {
        $organization = $this->createOrganization('Sem concessão '.bin2hex(random_bytes(3)));
        $this->client->request('GET', '/pt_BR/admin/base-operacional/motoristas/new');
        $this->client->submitForm('Salvar registro', [
            'education_entity[fullName]' => 'Motorista negado',
            'education_entity[cpf]' => str_pad((string) random_int(0, 99_999_999_999), 11, '0', \STR_PAD_LEFT),
            'education_entity[cnh]' => 'CNH-'.bin2hex(random_bytes(5)),
            'education_entity[cnhExpiryDate]' => '2030-12-31',
            'education_entity[cnhCategory]' => 'B',
            'education_entity[organization]' => $organization->getId(),
            'education_entity[administrativeModule]' => 'health',
            'education_entity[status]' => 'Ativo',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSelectorTextContains('form', 'não possui concessão ativa');
    }

    public function testAdminCannotCreateDriverWithDuplicateCpfOrCnh(): void
    {
        $organization = $this->grantAdminDriverCreation('education');
        $existing = new Driver();
        $existing->setFullName('Motorista existente');
        $existing->setCpf('12345678901');
        $existing->setCnh('CNH-DUPLICADA');
        $existing->setCnhExpiryDate(new \DateTimeImmutable('2030-12-31'));
        $existing->setCnhCategory('B');
        $existing->setOrganization($organization);
        $existing->setAdministrativeModule('education');
        $this->getEntityManager()->persist($existing);
        $this->getEntityManager()->flush();

        $this->client->request('GET', '/pt_BR/admin/base-operacional/motoristas/new');
        $this->client->submitForm('Salvar registro', [
            'education_entity[fullName]' => 'Motorista duplicado',
            'education_entity[cpf]' => '123.456.789-01',
            'education_entity[cnh]' => 'CNH-DUPLICADA',
            'education_entity[cnhExpiryDate]' => '2030-12-31',
            'education_entity[cnhCategory]' => 'B',
            'education_entity[organization]' => $organization->getId(),
            'education_entity[administrativeModule]' => 'education',
            'education_entity[status]' => 'Ativo',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSelectorTextContains('form', 'Este CPF ja esta cadastrado.');
        $this->assertSelectorTextContains('form', 'Esta CNH ja esta cadastrada.');
        $this->assertSame(1, $this->getEntityManager()->getRepository(Driver::class)->count(['cpf' => '12345678901']));
    }

    public function testAdminCreateInternalUser(): void
    {
        $username = 'usuario_'.mt_rand(1000, 9999);

        $this->client->request('GET', '/pt_BR/admin/base-operacional/usuarios-internos/new');
        $this->assertSelectorTextContains('h1', 'Incluir novo usuarios internos');

        $this->client->submitForm('Salvar registro', [
            'education_entity[fullName]' => 'Usuario Interno Teste',
            'education_entity[username]' => $username,
            'education_entity[email]' => $username.'@teste.local',
            'education_entity[roles]' => [User::ROLE_USER],
            'education_entity[plainPassword]' => 'senha-teste',
            'education_entity[isActive]' => '1',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/base-operacional/usuarios-internos', Response::HTTP_SEE_OTHER);

        $user = $this->getEntityManager()->getRepository(User::class)->findOneBy(['username' => $username]);

        $this->assertInstanceOf(User::class, $user);
        $this->assertSame('Usuario Interno Teste', $user->getFullName());
        $this->assertSame($username.'@teste.local', $user->getEmail());
        $this->assertContains(User::ROLE_USER, $user->getRoles());
        $this->assertTrue($user->isActive());
        $passwordHasher = $this->client->getContainer()->get(UserPasswordHasherInterface::class);
        $this->assertTrue($passwordHasher->isPasswordValid($user, 'senha-teste'));
        $this->assertNull($user->getPlainPassword());
    }

    public function testAdminCannotCreateInternalUserWithoutAPassword(): void
    {
        $username = 'sem_senha_'.mt_rand(1000, 9999);

        $this->client->request('GET', '/pt_BR/admin/base-operacional/usuarios-internos/new');
        $this->assertResponseIsSuccessful();
        $this->client->submitForm('Salvar registro', [
            'education_entity[fullName]' => 'Usuario Sem Senha',
            'education_entity[username]' => $username,
            'education_entity[email]' => $username.'@example.test',
            'education_entity[roles]' => [User::ROLE_USER],
            'education_entity[plainPassword]' => '',
            'education_entity[isActive]' => '1',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSelectorTextContains('form[name="education_entity"]', 'Informe uma senha para o novo usuario.');
        $this->assertNull($this->getEntityManager()->getRepository(User::class)->findOneBy(['username' => $username]));
    }

    public function testAdminCreateTransportOperator(): void
    {
        $cnpj = mt_rand(10, 99).'.'.mt_rand(100, 999).'.'.mt_rand(100, 999).'/'.mt_rand(1000, 9999).'-'.mt_rand(10, 99);

        $this->client->request('GET', '/pt_BR/admin/base-operacional/operadores-prestadores');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h2', 'Lista paginada do cadastro');

        $this->client->request('GET', '/pt_BR/admin/base-operacional/operadores-prestadores/new');
        $this->assertSelectorTextContains('h1', 'Incluir novo operadores e prestadores');
        $this->client->submitForm('Salvar registro', [
            'education_entity[companyName]' => 'Cooperativa Transporte Teste',
            'education_entity[cnpj]' => $cnpj,
            'education_entity[contact]' => '(83) 99999-0000',
            'education_entity[contractType]' => 'Cooperativa',
            'education_entity[status]' => 'Ativo',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/base-operacional/operadores-prestadores', Response::HTTP_SEE_OTHER);

        $operator = $this->getEntityManager()->getRepository(TransportOperator::class)->findOneBy(['cnpj' => $cnpj]);

        $this->assertInstanceOf(TransportOperator::class, $operator);
        $this->assertSame('Cooperativa Transporte Teste', $operator->getCompanyName());
        $this->assertSame('Cooperativa', $operator->getContractType());
        $this->assertSame('Ativo', $operator->getStatus());
        $this->assertTrue($operator->isActive());
    }

    public function testAdminCreateSupervisorWithLinkedAccount(): void
    {
        $cpf = '500'.str_pad((string) random_int(0, 99999999), 8, '0', \STR_PAD_LEFT);
        $formattedCpf = substr($cpf, 0, 3).'.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-'.substr($cpf, 9, 2);
        $username = 'supervisor_'.mt_rand(1000, 9999);
        $email = $username.'@teste.local';
        $password = 'senha-supervisor';

        $this->client->request('GET', '/pt_BR/admin/base-operacional/monitores');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Supervisores');
        $this->assertSelectorExists('a[href="/pt_BR/admin/base-operacional/monitores/new"]');

        $this->client->request('GET', '/pt_BR/admin/base-operacional/monitores/new');
        $this->assertSelectorTextContains('h1', 'Incluir novo supervisores');
        $this->client->submitForm('Salvar registro', [
            'education_entity[fullName]' => 'Supervisor Administrativo',
            'education_entity[cpf]' => $formattedCpf,
            'education_entity[phone]' => '(83) 90000-0000',
            'education_entity[username]' => $username,
            'education_entity[email]' => $email,
            'education_entity[plainPassword]' => $password,
            'education_entity[qualification]' => 'Supervisao operacional',
            'education_entity[status]' => 'Ativo',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/base-operacional/monitores', Response::HTTP_SEE_OTHER);

        $supervisor = $this->getEntityManager()->getRepository(Supervisor::class)->findOneBy(['cpf' => $cpf]);
        $this->assertInstanceOf(Supervisor::class, $supervisor);
        $this->assertSame('Supervisor Administrativo', $supervisor->getFullName());
        $this->assertSame($username, $supervisor->getUsername());
        $this->assertSame($email, $supervisor->getEmail());
        $this->assertSame('Supervisao operacional', $supervisor->getQualification());
        $this->assertSame('Ativo', $supervisor->getStatus());
        $this->assertInstanceOf(User::class, $supervisor->getUser());
        $this->assertContains(User::ROLE_SUPERVISOR, $supervisor->getUser()->getRoles());
        $this->assertNotSame($password, $supervisor->getUser()->getPassword());
        $this->assertNull($supervisor->getPlainPassword());

        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = $this->client->getContainer()->get(UserPasswordHasherInterface::class);
        $this->assertTrue($passwordHasher->isPasswordValid($supervisor->getUser(), $password));
    }

    public function testApprovedSupervisorRegistrationAppearsInPaginatedList(): void
    {
        $username = 'supervisor_aprovado_'.mt_rand(1000, 9999);
        $cpf = '600'.str_pad((string) random_int(0, 99999999), 8, '0', \STR_PAD_LEFT);

        $registration = new SupervisorRegistrationRequest();
        $registration->setFullName('Supervisor Aprovado');
        $registration->setCpf($cpf);
        $registration->setPhone('(83) 98888-0000');
        $registration->setUsername($username);
        $registration->setEmail($username.'@teste.local');

        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = $this->client->getContainer()->get(UserPasswordHasherInterface::class);
        $temporaryUser = new User();
        $temporaryUser->setUsername($username);
        $registration->setPasswordHash($passwordHasher->hashPassword($temporaryUser, 'senha-aprovada'));

        $entityManager = $this->getEntityManager();
        $entityManager->persist($registration);
        $entityManager->flush();

        $crawler = $this->client->request('GET', '/pt_BR/admin/supervisor-registrations');
        $this->assertResponseIsSuccessful();

        $form = $crawler->filter(\sprintf('form[action="/pt_BR/admin/supervisor-registrations/%d/approve"]', $registration->getId()))->form();
        $this->client->submit($form);

        $this->assertResponseRedirects('/pt_BR/admin/base-operacional/monitores', Response::HTTP_SEE_OTHER);

        $supervisor = $entityManager->getRepository(Supervisor::class)->findOneBy(['cpf' => $cpf]);
        $this->assertInstanceOf(Supervisor::class, $supervisor);
        $this->assertSame('Supervisor Aprovado', $supervisor->getFullName());
        $this->assertSame($username, $supervisor->getUsername());
        $this->assertSame($username.'@teste.local', $supervisor->getEmail());
        $this->assertSame('Ativo', $supervisor->getStatus());

        $this->client->request('GET', '/pt_BR/admin/base-operacional/monitores');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h2', 'Lista paginada do cadastro');
        $this->assertSelectorTextContains('body', 'Supervisor Aprovado');
    }

    public function testAdminCreateVehicle(): void
    {
        $plate = 'ABC'.mt_rand(1000, 9999);

        $this->client->request('GET', '/pt_BR/admin/base-operacional/veiculos');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h2', 'Lista paginada do cadastro');

        $this->client->request('GET', '/pt_BR/admin/base-operacional/veiculos/new');
        $this->assertSelectorTextContains('h1', 'Incluir novo veiculos');
        $this->client->submitForm('Salvar registro', [
            'education_entity[plate]' => $plate,
            'education_entity[prefix]' => 'VEI-'.mt_rand(100, 999),
            'education_entity[model]' => 'Micro-onibus teste',
            'education_entity[capacity]' => '32',
            'education_entity[accessible]' => '1',
            'education_entity[operationalStatus]' => 'Ativo',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/base-operacional/veiculos', Response::HTTP_SEE_OTHER);

        $vehicle = $this->getEntityManager()->getRepository(Vehicle::class)->findOneBy(['plate' => $plate]);

        $this->assertInstanceOf(Vehicle::class, $vehicle);
        $this->assertSame('Micro-onibus teste', $vehicle->getModel());
        $this->assertSame(32, $vehicle->getCapacity());
        $this->assertTrue($vehicle->isAccessible());
        $this->assertSame('Ativo', $vehicle->getOperationalStatus());
        $this->assertTrue($vehicle->isActive());
    }

    private function createSchoolFixture(): School
    {
        $school = new School();
        $school->setUnitName('Escola fixture '.mt_rand());
        $school->setInepCode('FIX-'.mt_rand());
        $school->setAddress('Endereco fixture');
        $school->setNetwork('Municipal');
        $school->setManagerName('Gestor fixture');
        $school->setGeoReference('-7.0000,-35.0000');

        $entityManager = $this->getEntityManager();
        $entityManager->persist($school);
        $entityManager->flush();

        return $school;
    }

    private function findSchoolByInepCode(string $inepCode): ?School
    {
        return $this->getEntityManager()->getRepository(School::class)->findOneBy(['inepCode' => $inepCode]);
    }

    private function getEntityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        return $entityManager;
    }

    private function grantAdminDriverCreation(string $module): Organization
    {
        $organization = $this->createOrganization('Org '.bin2hex(random_bytes(3)));
        $manager = $this->client->getContainer()->get(AuthorizationGrantManager::class);
        $admin = $this->client->getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $admin);
        $manager->grant($admin, $organization, 'driver_create', $module, 'driver', $admin);

        return $organization;
    }

    private function createOrganization(string $name): Organization
    {
        $manager = $this->client->getContainer()->get(OrganizationManager::class);
        $admin = $this->client->getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $admin);
        $type = $manager->createType('driver_'.bin2hex(random_bytes(3)), 'Tipo motorista');

        return $manager->create($name, $type, null, $admin);
    }
}
