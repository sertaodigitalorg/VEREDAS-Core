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

use App\Education\RegistryCatalog;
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
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testAdministrativeNavigationKeepsExistingDestinations(): void
    {
        $dashboard = $this->client->request('GET', '/pt_BR/admin/dashboard');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#admin-management-menu', 'Gestão');
        $menu = $dashboard->filter('nav.app-navbar .navbar-nav > li > .nav-link')
            ->each(static fn ($item): string => trim($item->text()));
        self::assertContains('Gestão', $menu);
        self::assertContains('Operacional', $menu);
        foreach (['Dashboard', 'Módulos', 'Comunicados', 'IA', 'Configurações'] as $label) {
            self::assertContains($label, $menu);
        }
        self::assertNotContains('Gestor', $menu);
        self::assertNotContains('Base', $menu);
        self::assertNotContains('Cadastros', $menu);
        self::assertSelectorExists('a#admin-management-menu[href="/pt_BR/admin/gestao"]');
        self::assertSelectorExists('a#admin-settings-menu[href="/pt_BR/admin/configuracoes"]');
        self::assertSelectorExists('button#admin-modules-menu[data-bs-toggle="dropdown"]');
        foreach ([
            '/pt_BR/admin/gestao/estrutura/administradores',
            '/pt_BR/admin/base-operacional/gestores',
            '/pt_BR/admin/base-operacional/monitores',
            '/pt_BR/admin/gestao/estrutura/equipe-operacional',
            '/pt_BR/admin/base-operacional/usuarios-internos',
            '/pt_BR/admin/gestao/solicitacoes-de-acesso',
            '/pt_BR/admin/gestao/estrutura/orgaos-secretarias',
            '/pt_BR/admin/gestao/estrutura/unidades-administrativas',
            '/pt_BR/admin/gestao/estrutura/cargos-funcoes',
        ] as $url) {
            $management = $this->client->request('GET', '/pt_BR/admin/gestao');
            self::assertResponseIsSuccessful();
            $this->client->click($management->filter('a.hub-card-link[href="'.$url.'"]')->link());
            self::assertResponseIsSuccessful($url);
        }
        foreach ([
            '/pt_BR/admin/supervisor-registrations/gestor',
            '/pt_BR/admin/supervisor-registrations',
        ] as $url) {
            $accessRequests = $this->client->request('GET', '/pt_BR/admin/gestao/solicitacoes-de-acesso');
            self::assertResponseIsSuccessful();
            $this->client->click($accessRequests->filter('a.hub-card-link[href="'.$url.'"]')->link());
            self::assertResponseIsSuccessful($url);
        }

        $this->client->request('GET', '/pt_BR/admin/dashboard');
        self::assertSelectorExists('a.nav-link[href="/pt_BR/admin/base-operacional"]');
        self::assertSelectorTextContains('a.nav-link[href="/pt_BR/admin/base-operacional"]', 'Operacional');
        self::assertSelectorCount(2, '[aria-labelledby="admin-modules-menu"] a');
        self::assertSelectorExists('[aria-labelledby="admin-modules-menu"] a[href="/pt_BR/admin/education"]');
        self::assertSelectorExists('[aria-labelledby="admin-modules-menu"] a[href="/pt_BR/admin/health"]');
        foreach (['/pt_BR/admin/post/', '/pt_BR/admin/ai/'] as $url) {
            $dashboard = $this->client->request('GET', '/pt_BR/admin/dashboard');
            $this->client->click($dashboard->filter('a.nav-link[href="'.$url.'"]')->link());
            self::assertResponseIsSuccessful();
        }
        $this->client->request('GET', '/pt_BR/admin/post/new');
        self::assertResponseIsSuccessful();
        foreach ([
            '/pt_BR/admin/layout/mural',
            '/pt_BR/admin/layout/hub',
            '/pt_BR/admin/layout/login',
            '/pt_BR/admin/driver-login-branding',
            '/pt_BR/admin/supervisor-login-branding',
            '/pt_BR/admin/settings/institutional',
            '/pt_BR/admin/base-operacional/perfis-permissoes',
            '/pt_BR/admin/base-operacional/dispositivos-edge',
            '/pt_BR/admin/configuracoes/estrutura/parametros-sistema',
            '/pt_BR/admin/configuracoes/estrutura/integracoes',
            '/pt_BR/admin/configuracoes/estrutura/auditoria',
            '/pt_BR/admin/configuracoes/paineis',
            '/pt_BR/admin/painel-monitoramento',
        ] as $url) {
            $settings = $this->client->request('GET', '/pt_BR/admin/configuracoes');
            self::assertResponseIsSuccessful();
            $this->client->click($settings->filter('a.hub-card-link[href="'.$url.'"]')->link());
            self::assertResponseIsSuccessful($url);
        }
        $settings = $this->client->request('GET', '/pt_BR/admin/configuracoes');
        $this->client->click($settings->filter('a.hub-card-link[href^="/pt_BR/admin/layout/modulos"]')->link());
        self::assertResponseIsSuccessful();
    }

    public function testExistingHubCardsKeepWorking(): void
    {
        foreach ([
            '/pt_BR/admin/base-operacional' => [
                'veiculos', 'motoristas', 'garagens-patios',
                'operadores-prestadores', 'motivos-ocorrencia', 'enderecos-operacionais',
            ],
            '/pt_BR/admin/education' => [
                'alunos', 'responsaveis', 'matriculas', 'escolas', 'turmas', 'turnos', 'calendario-letivo',
                'linhas-escolares', 'paradas-escolares', 'vinculos-transporte', 'solicitacoes',
            ],
            '/pt_BR/admin/health' => [
                'pacientes', 'profissionais-saude', 'unidades-saude', 'agendamentos', 'transporte-sanitario',
            ],
        ] as $hub => $slugs) {
            $dashboard = $this->client->request('GET', '/pt_BR/admin/dashboard');
            $crawler = $this->client->click($dashboard->filter('a.nav-link[href="'.$hub.'"], [aria-labelledby="admin-modules-menu"] a[href="'.$hub.'"]')->first()->link());
            self::assertResponseIsSuccessful();
            $links = $crawler->filter('a.hub-card-link')->each(static fn ($link): string => $link->attr('href'));
            $expected = array_map(static fn (string $slug): string => $hub.'/'.$slug, $slugs);
            self::assertEqualsCanonicalizing($expected, $links);
            foreach ($expected as $url) {
                $crawler = $this->client->request('GET', $hub);
                $this->client->click($crawler->filter('a.hub-card-link[href="'.$url.'"]')->link());
                self::assertResponseIsSuccessful($url);
            }
        }
    }

    public function testHubDistinguishesExistingRegistriesFromPlannedStructures(): void
    {
        $hub = $this->client->request('GET', '/pt_BR/admin/base-operacional');
        self::assertResponseIsSuccessful();
        foreach (['veiculos', 'motoristas', 'operadores-prestadores'] as $slug) {
            $card = $hub->filter('a.hub-card-link[href="/pt_BR/admin/base-operacional/'.$slug.'"]');
            self::assertStringContainsString('Cadastro disponivel', $card->text());
        }
        foreach (['garagens-patios', 'motivos-ocorrencia', 'enderecos-operacionais'] as $slug) {
            $card = $hub->filter('a.hub-card-link[href="/pt_BR/admin/base-operacional/'.$slug.'"]');
            self::assertStringContainsString('Estrutura prevista', $card->text());
        }
        foreach (['monitores', 'gestores', 'usuarios-internos', 'perfis-permissoes', 'dispositivos-edge'] as $slug) {
            self::assertSelectorNotExists('a.hub-card-link[href="/pt_BR/admin/base-operacional/'.$slug.'"]');
        }
        $managementHub = $this->client->request('GET', '/pt_BR/admin/gestao');
        self::assertResponseIsSuccessful();
        foreach (['gestores', 'monitores', 'usuarios-internos'] as $slug) {
            $card = $managementHub->filter('a.hub-card-link[href="/pt_BR/admin/base-operacional/'.$slug.'"]');
            self::assertStringContainsString('Cadastro disponível', $card->text());
        }
        foreach (['administradores', 'equipe-operacional', 'orgaos-secretarias', 'unidades-administrativas', 'cargos-funcoes'] as $slug) {
            $card = $managementHub->filter('a.hub-card-link[href="/pt_BR/admin/gestao/estrutura/'.$slug.'"]');
            self::assertStringContainsString('Estrutura prevista', $card->text());
        }
        $settingsHub = $this->client->request('GET', '/pt_BR/admin/configuracoes');
        self::assertResponseIsSuccessful();
        foreach (['perfis-permissoes', 'dispositivos-edge'] as $slug) {
            $card = $settingsHub->filter('a.hub-card-link[href="/pt_BR/admin/base-operacional/'.$slug.'"]');
            self::assertStringContainsString('Estrutura prevista', $card->text());
        }
        foreach (['parametros-sistema', 'integracoes', 'auditoria'] as $slug) {
            $card = $settingsHub->filter('a.hub-card-link[href="/pt_BR/admin/configuracoes/estrutura/'.$slug.'"]');
            self::assertStringContainsString('Estrutura prevista', $card->text());
        }
        $hub = $this->client->request('GET', '/pt_BR/admin/base-operacional');

        $this->client->click($hub->filter('a.hub-card-link[href="/pt_BR/admin/base-operacional/garagens-patios"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="status"]', 'Cadastro ainda nao disponivel');
        self::assertSelectorNotExists('a[href="/pt_BR/admin/base-operacional/garagens-patios/new"]');
        foreach (['dispositivos-edge', 'garagens-patios', 'perfis-permissoes', 'motivos-ocorrencia', 'enderecos-operacionais'] as $slug) {
            foreach (['GET', 'POST'] as $method) {
                $this->client->request($method, '/pt_BR/admin/base-operacional/'.$slug.'/new');
                self::assertResponseStatusCodeSame(404);
            }
        }
    }

    public static function nonAdminRoles(): iterable
    {
        yield 'gestor' => [User::ROLE_MANAGER];
        yield 'time técnico' => [User::ROLE_OPERATIONS_TECHNICIAN];
        yield 'supervisor' => [User::ROLE_SUPERVISOR];
        yield 'usuário' => [User::ROLE_USER];
    }

    #[DataProvider('nonAdminRoles')]
    public function testNonAdminCannotAccessHubCardsOrApprovalRoutesDirectly(string $role): void
    {
        $user = new User();
        $user->setUsername('nav_'.bin2hex(random_bytes(5)));
        $user->setFullName('Usuario de teste');
        $user->setEmail($user->getUsername().'@example.test');
        $user->setPassword('unused');
        $user->setRoles([$role]);
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();
        $this->client->loginUser($user);

        $managerAllowedSlugs = ['motoristas', 'monitores', 'veiculos', 'gestores'];
        $catalog = new RegistryCatalog();
        foreach ([
            '/pt_BR/admin/base-operacional' => $catalog->shared(),
            '/pt_BR/admin/education' => $catalog->education(),
            '/pt_BR/admin/health' => $catalog->health(),
        ] as $hub => $registries) {
            $this->client->request('GET', $hub);
            self::assertResponseStatusCodeSame(403);
            foreach ($registries as $registry) {
                $this->client->request('GET', $hub.'/'.$registry['slug']);
                if (User::ROLE_MANAGER === $role && '/pt_BR/admin/base-operacional' === $hub && \in_array($registry['slug'], $managerAllowedSlugs, true)) {
                    self::assertResponseIsSuccessful();
                } else {
                    self::assertResponseStatusCodeSame(403);
                }
            }
        }
        foreach ([
            '/pt_BR/admin/gestao',
            '/pt_BR/admin/gestao/solicitacoes-de-acesso',
            '/pt_BR/admin/gestao/estrutura/administradores',
            '/pt_BR/admin/configuracoes/estrutura/auditoria',
        ] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403);
        }
        $this->client->request('GET', '/pt_BR/admin/configuracoes');
        if (User::ROLE_MANAGER === $role || User::ROLE_OPERATIONS_TECHNICIAN === $role) {
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('a.hub-card-link[href="/pt_BR/admin/layout/mural"]');
            self::assertSelectorNotExists('a.hub-card-link[href="/pt_BR/admin/driver-login-branding"], a.hub-card-link[href="/pt_BR/admin/settings/institutional"], a.hub-card-link[href="/pt_BR/admin/base-operacional/perfis-permissoes"]');
        } else {
            self::assertResponseStatusCodeSame(403);
        }
        foreach (['/pt_BR/admin/supervisor-registrations', '/pt_BR/admin/supervisor-registrations/gestor'] as $url) {
            $this->client->request('GET', $url);
            if (User::ROLE_MANAGER === $role) {
                self::assertResponseIsSuccessful();
            } else {
                self::assertResponseStatusCodeSame(403);
                $this->client->request('POST', $url.'/1/approve');
                self::assertResponseStatusCodeSame(403);
            }
        }
        foreach ([
            '/pt_BR/admin/base-operacional/motoristas',
            '/pt_BR/admin/education/alunos',
            '/pt_BR/admin/health/pacientes',
        ] as $url) {
            $this->client->request('GET', $url.'/new');
            if (User::ROLE_MANAGER === $role && '/pt_BR/admin/base-operacional/motoristas' === $url) {
                self::assertResponseIsSuccessful();
                continue;
            }
            self::assertResponseStatusCodeSame(403);
            $this->client->request('POST', $url.'/1/inactivate');
            self::assertResponseStatusCodeSame(403);
        }
        foreach ([
            ['GET', '/pt_BR/admin/post/'],
            ['GET', '/pt_BR/admin/post/new'],
            ['POST', '/pt_BR/admin/post/new'],
            ['GET', '/pt_BR/admin/ai/'],
            ['POST', '/pt_BR/admin/ai/ask'],
            ['GET', '/pt_BR/admin/driver-login-branding'],
            ['POST', '/pt_BR/admin/driver-login-branding'],
            ['GET', '/pt_BR/admin/supervisor-login-branding'],
            ['POST', '/pt_BR/admin/supervisor-login-branding'],
        ] as [$method, $url]) {
            $this->client->request($method, $url);
            self::assertResponseStatusCodeSame(403);
        }
        foreach ([
            '/pt_BR/admin/base-operacional/usuarios-internos/'.$user->getId(),
            '/pt_BR/admin/education/alunos/1',
            '/pt_BR/admin/health/pacientes/1',
        ] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testAdminCanViewExistingRecordsWithoutExposingPasswords(): void
    {
        $school = $this->createSchoolFixture();
        $index = $this->client->request('GET', '/pt_BR/admin/education/escolas?status=all');
        $this->client->click($index->filter('a[href="/pt_BR/admin/education/escolas/'.$school->getId().'"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', $school->getUnitName());
        self::assertSelectorExists('a[href="/pt_BR/admin/education/escolas/'.$school->getId().'/edit"]');
        self::assertSelectorNotExists('#main form');

        $entityManager = $this->getEntityManager();
        $vehicle = new Vehicle();
        $vehicle->setPlate('TEST-123');
        $vehicle->setModel('Veiculo de teste');
        $vehicle->setCapacity(0);
        $vehicle->setAccessible(false);
        $entityManager->persist($vehicle);
        $entityManager->flush();
        $details = $this->client->request('GET', '/pt_BR/admin/base-operacional/veiculos/'.$vehicle->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', 'Nao informado');
        self::assertSame('0', $details->filterXPath('//dt[normalize-space()="Capacidade"]/following-sibling::dd[1]')->text());
        self::assertSame('Nao', $details->filterXPath('//dt[normalize-space()="Acessibilidade"]/following-sibling::dd[1]')->text());

        $entityManager = $this->getEntityManager();
        $user = $entityManager->getRepository(User::class)->findOneBy(['username' => 'john_user']);
        self::assertNotNull($user);
        $user->setFullName('Teste <script>alert(1)</script>');
        $user->setIsActive(false);
        $entityManager->flush();
        $passwordHash = $user->getPassword();
        $this->client->request('GET', '/pt_BR/admin/base-operacional/usuarios-internos/'.$user->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', 'Teste <script>alert(1)</script>');
        self::assertSelectorTextContains('dl', 'Inativo');
        self::assertSelectorTextContains('dl', 'Usuario');
        self::assertSelectorNotExists('dl script, input[type="password"]');
        self::assertStringNotContainsString((string) $passwordHash, (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $this->client->request('GET', '/pt_BR/admin/base-operacional/garagens-patios/1');
        self::assertResponseStatusCodeSame(404);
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
        $this->client->request('GET', '/pt_BR/admin/base-operacional/motoristas/'.$driver->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', '31/12/2030');
        self::assertStringNotContainsString((string) $driver->getPassword(), (string) $this->client->getResponse()->getContent());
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

    public static function duplicateDriverIdentifiers(): iterable
    {
        yield 'new driver with duplicate CPF' => [false, 'cpf'];
        yield 'new driver with duplicate CNH' => [false, 'cnh'];
        yield 'existing driver with duplicate CPF' => [true, 'cpf'];
        yield 'existing driver with duplicate CNH' => [true, 'cnh'];
    }

    #[DataProvider('duplicateDriverIdentifiers')]
    public function testAdminCannotSaveDuplicateDriverIdentifiers(bool $editing, string $field): void
    {
        $organization = $this->grantAdminDriverCreation('education');
        $existing = $this->createDriverForIdentifierTest($organization);
        $target = $editing ? $this->createDriverForIdentifierTest($organization) : null;
        $cpf = $target?->getCpf() ?? (string) random_int(10000000000, 99999999999);
        $cnh = $target?->getCnh() ?? 'CNH-'.bin2hex(random_bytes(6));
        if ('cpf' === $field) {
            $cpf = $existing->getCpf();
            $cpf = substr($cpf, 0, 3).'.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-'.substr($cpf, 9);
        } else {
            $cnh = $existing->getCnh();
        }

        $path = '/pt_BR/admin/base-operacional/motoristas/';
        $this->client->request('GET', $path.($editing ? $target->getId().'/edit' : 'new'));
        $this->client->submitForm($editing ? 'Salvar alteracoes' : 'Salvar registro', [
            'education_entity[fullName]' => 'Motorista de teste',
            'education_entity[cpf]' => $cpf,
            'education_entity[cnh]' => $cnh,
            'education_entity[cnhExpiryDate]' => '2030-12-31',
            'education_entity[cnhCategory]' => 'B',
            'education_entity[organization]' => $organization->getId(),
            'education_entity[administrativeModule]' => 'education',
            'education_entity[status]' => 'Ativo',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'cpf' === $field ? 'Este CPF ja esta cadastrado.' : 'Esta CNH ja esta cadastrada.');
        $this->getEntityManager()->clear();
        $repository = $this->getEntityManager()->getRepository(Driver::class);
        self::assertSame(1, $repository->count([$field => 'cpf' === $field ? $existing->getCpf() : $existing->getCnh()]));
    }

    public function testAdminCanEditDriverWithoutChangingIdentifiers(): void
    {
        $organization = $this->grantAdminDriverCreation('education');
        $driver = $this->createDriverForIdentifierTest($organization);
        $this->client->request('GET', '/pt_BR/admin/base-operacional/motoristas/'.$driver->getId().'/edit');
        $this->client->submitForm('Salvar alteracoes', [
            'education_entity[fullName]' => 'Motorista atualizado',
        ]);
        self::assertResponseRedirects('/pt_BR/admin/base-operacional/motoristas', Response::HTTP_SEE_OTHER);
    }

    private function createDriverForIdentifierTest(\App\Entity\Organization\Organization $organization): Driver
    {
        $driver = new Driver();
        $driver->setFullName('Motorista sintetico');
        $driver->setCpf((string) random_int(10000000000, 99999999999));
        $driver->setCnh('CNH-'.bin2hex(random_bytes(6)));
        $driver->setCnhExpiryDate(new \DateTimeImmutable('2030-12-31'));
        $driver->setCnhCategory('B');
        $driver->setOrganization($organization);
        $driver->setAdministrativeModule('education');
        $this->getEntityManager()->persist($driver);
        $this->getEntityManager()->flush();

        return $driver;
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
        foreach (['', '/edit'] as $suffix) {
            $this->client->request('GET', '/pt_BR/admin/base-operacional/gestores/'.$supervisor->getId().$suffix);
            self::assertResponseStatusCodeSame(404);
        }

        $this->client->request('GET', '/pt_BR/admin/base-operacional/monitores/'.$supervisor->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', $username);
        self::assertSelectorTextContains('dl', $email);
        self::assertStringNotContainsString((string) $supervisor->getUser()->getPassword(), (string) $this->client->getResponse()->getContent());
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
