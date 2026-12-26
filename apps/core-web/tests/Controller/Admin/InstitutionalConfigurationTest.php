<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\InstitutionalConfiguration;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class InstitutionalConfigurationTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $admin = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        $this->client->loginUser($admin);
    }

    public function testAdminCanConfigureMunicipalIdentityAndTimezoneWithSyntheticData(): void
    {
        $crawler = $this->client->request('GET', '/pt_BR/admin/settings/institutional');
        $this->assertResponseIsSuccessful();

        $token = (string) $crawler->filter('input[name="token"]')->attr('value');
        $this->client->request('POST', '/pt_BR/admin/settings/institutional', [
            'token' => $token,
            'municipalityName' => 'Prefeitura Municipal Sintetica',
            'stateCode' => 'pb',
            'ibgeCode' => '2509156',
            'cnpj' => '11.222.333/0001-81',
            'timezone' => 'America/Fortaleza',
            'supportEmail' => 'suporte@municipio.example.org',
            'supportPhone' => '(83) 3555-0000',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/settings/institutional', Response::HTTP_SEE_OTHER);

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $records = $em->getRepository(InstitutionalConfiguration::class)->findAll();
        $this->assertCount(1, $records);
        $config = $records[0];
        $this->assertSame(InstitutionalConfiguration::SINGLETON_ID, $config->getId());
        $this->assertSame(InstitutionalConfiguration::SINGLETON_KEY, $config->getSingletonKey());
        $this->assertSame('Prefeitura Municipal Sintetica', $config->getMunicipalityName());
        $this->assertSame('PB', $config->getStateCode());
        $this->assertSame('2509156', $config->getIbgeCode());
        $this->assertSame('11222333000181', $config->getCnpj());
        $this->assertSame('America/Fortaleza', $config->getTimezone());
    }

    public function testRepeatedUpdatesPreserveSingletonRecordWithoutTenantId(): void
    {
        $crawler = $this->client->request('GET', '/pt_BR/admin/settings/institutional');
        $token = (string) $crawler->filter('input[name="token"]')->attr('value');

        foreach (['America/Fortaleza', 'America/Sao_Paulo'] as $tz) {
            $this->client->request('POST', '/pt_BR/admin/settings/institutional', [
                'token' => $token,
                'municipalityName' => 'Municipio Teste '.$tz,
                'stateCode' => 'PE',
                'timezone' => $tz,
            ]);
            $this->assertResponseRedirects('/pt_BR/admin/settings/institutional', Response::HTTP_SEE_OTHER);
            $crawler = $this->client->followRedirect();
            $token = (string) $crawler->filter('input[name="token"]')->attr('value');
        }

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $columns = $em->getClassMetadata(InstitutionalConfiguration::class)->getColumnNames();
        $this->assertNotContains('tenant_id', $columns);
        $this->assertSame(1, $em->getRepository(InstitutionalConfiguration::class)->count([]));
    }

    public function testDatabaseEnforcesUniquenessForSingletonConfiguration(): void
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $em->getConnection();

        $connection->executeStatement('DELETE FROM core_institutional_configuration');
        $connection->insert('core_institutional_configuration', [
            'id' => 1,
            'singleton_key' => InstitutionalConfiguration::SINGLETON_KEY,
            'municipality_name' => 'Municipio Unico',
            'state_code' => 'PB',
            'timezone' => 'America/Fortaleza',
            'updated_at' => '2026-12-24 18:00:00',
        ]);

        $this->expectException(UniqueConstraintViolationException::class);
        $connection->insert('core_institutional_configuration', [
            'id' => 2,
            'singleton_key' => InstitutionalConfiguration::SINGLETON_KEY,
            'municipality_name' => 'Segundo Municipio',
            'state_code' => 'PE',
            'timezone' => 'America/Recife',
            'updated_at' => '2026-12-24 18:05:00',
        ]);
    }

    public function testInvalidTimezoneIsRejectedWith422(): void
    {
        $crawler = $this->client->request('GET', '/pt_BR/admin/settings/institutional');
        $token = (string) $crawler->filter('input[name="token"]')->attr('value');

        $this->client->request('POST', '/pt_BR/admin/settings/institutional', [
            'token' => $token,
            'municipalityName' => 'Prefeitura Teste',
            'stateCode' => 'PB',
            'timezone' => 'Mars/Olympus_Mons',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSelectorTextContains('.alert-danger', 'fuso horario IANA valido');
    }

    public function testNonAdminCannotAccessInstitutionalConfiguration(): void
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneByUsername('john_user');
        $this->assertInstanceOf(User::class, $user);
        $this->client->loginUser($user);

        $this->client->request('GET', '/pt_BR/admin/settings/institutional');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
