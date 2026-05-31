<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Education\School;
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