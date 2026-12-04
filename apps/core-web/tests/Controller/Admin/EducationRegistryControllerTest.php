<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Education\School;
use App\Entity\Operations\Driver;
use App\Entity\Operations\TransportOperator;
use App\Entity\Operations\Vehicle;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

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

        $this->client->request('GET', sprintf('/pt_BR/admin/education/escolas/%d/edit', $school->getId()));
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
        $crawler = $this->client->request('GET', sprintf('/pt_BR/admin/education/escolas/%d/edit', $school->getId()));

        $form = $crawler->filter(sprintf('form[action="/pt_BR/admin/education/escolas/%d/inactivate"]', $school->getId()))->form();
        $this->client->submit($form);

        $this->assertResponseRedirects('/pt_BR/admin/education/escolas', Response::HTTP_SEE_OTHER);

        $inactivatedSchool = $this->findSchoolByInepCode($school->getInepCode());

        $this->assertNotNull($inactivatedSchool);
        $this->assertFalse($inactivatedSchool->isActive());
    }

    public function testAdminCreateDriver(): void
    {
        $cpf = '123.456.'.mt_rand(100, 999).'-'.mt_rand(10, 99);
        $cnh = 'CNH-'.mt_rand();

        $this->client->request('GET', '/pt_BR/admin/base-operacional/motoristas');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h2', 'Lista paginada do cadastro');

        $this->client->request('GET', '/pt_BR/admin/base-operacional/motoristas/new');
        $this->assertSelectorTextContains('h1', 'Incluir novo motoristas');
        $this->client->submitForm('Salvar registro', [
            'education_entity[fullName]' => 'Carlos Pereira',
            'education_entity[cpf]' => $cpf,
            'education_entity[cnh]' => $cnh,
            'education_entity[cnhExpiryDate]' => '2030-12-31',
            'education_entity[status]' => 'Ativo',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/base-operacional/motoristas', Response::HTTP_SEE_OTHER);

        $driver = $this->getEntityManager()->getRepository(Driver::class)->findOneBy(['cpf' => $cpf]);

        $this->assertInstanceOf(Driver::class, $driver);
        $this->assertSame('Carlos Pereira', $driver->getFullName());
        $this->assertSame($cnh, $driver->getCnh());
        $this->assertNull($driver->getOperator());
        $this->assertSame('Ativo', $driver->getStatus());
        $this->assertTrue($driver->isActive());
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
}