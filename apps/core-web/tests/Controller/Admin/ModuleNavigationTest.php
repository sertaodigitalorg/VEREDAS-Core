<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Organization\AuthorizationGrant;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Service\AuthorizationGrantManager;
use App\Service\ModuleAccessResolver;
use App\Service\OrganizationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ModuleNavigationTest extends WebTestCase
{
    public function testHealthOnlyManagerSeesHealthDirectlyAndCannotAccessEducation(): void
    {
        $client = self::createClient();
        $admin = $this->createUser(User::ROLE_ADMIN);
        $manager = $this->createUser(User::ROLE_MANAGER);
        $organization = $this->createOrganization($admin);
        $this->grantModule($manager, $organization, 'health', $admin);

        $client->loginUser($manager);
        $crawler = $client->request('GET', '/pt_BR/admin/gestor');

        self::assertResponseIsSuccessful();
        $menu = $crawler->filter('nav.app-navbar .navbar-nav > li > .nav-link')
            ->each(static fn ($item): string => trim($item->text()));
        self::assertSame(
            ['Dashboard', 'Gestão', 'Operacional', 'Saúde', 'Configurações'],
            \array_slice($menu, 0, 5),
        );
        self::assertNotContains('Gestor', $menu);
        self::assertNotContains('Módulos', $menu);
        self::assertNotContains('Comunicados', $menu);
        self::assertNotContains('IA', $menu);
        self::assertSelectorTextContains('a.nav-link.active[href="/pt_BR/admin/gestor"]', 'Dashboard');
        self::assertSelectorTextContains('a.nav-link[href="/pt_BR/admin/health"]', 'Saúde');
        self::assertSelectorNotExists('a[href="/pt_BR/admin/education"]');
        self::assertSelectorNotExists('button#admin-modules-menu');

        $client->request('GET', '/pt_BR/admin/health');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/pt_BR/admin/health/pacientes');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/pt_BR/admin/education');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/pt_BR/admin/education/alunos');
        self::assertResponseStatusCodeSame(403);
    }

    public function testEducationOnlyManagerSeesEducationDirectlyAndCannotAccessHealth(): void
    {
        $client = self::createClient();
        $admin = $this->createUser(User::ROLE_ADMIN);
        $manager = $this->createUser(User::ROLE_MANAGER);
        $organization = $this->createOrganization($admin);
        $this->grantModule($manager, $organization, 'education', $admin);

        $client->loginUser($manager);
        $client->request('GET', '/pt_BR/admin/gestor');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('a.nav-link[href="/pt_BR/admin/education"]', 'Educação');
        self::assertSelectorNotExists('a[href="/pt_BR/admin/health"]');
        self::assertSelectorNotExists('button#admin-modules-menu');

        $client->request('GET', '/pt_BR/admin/education');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/pt_BR/admin/education/alunos');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/pt_BR/admin/health');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/pt_BR/admin/health/pacientes');
        self::assertResponseStatusCodeSame(403);
    }

    public function testManagerWithTwoModulesSeesModulesDropdownWithOnlyGrantedModules(): void
    {
        $client = self::createClient();
        $admin = $this->createUser(User::ROLE_ADMIN);
        $manager = $this->createUser(User::ROLE_MANAGER);
        $organization = $this->createOrganization($admin);
        $this->grantModule($manager, $organization, 'health', $admin);
        $this->grantModule($manager, $organization, 'education', $admin);

        $client->loginUser($manager);
        $client->request('GET', '/pt_BR/admin/gestor');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('button#admin-modules-menu[data-bs-toggle="dropdown"]');
        self::assertSelectorCount(2, '[aria-labelledby="admin-modules-menu"] a');
        self::assertSelectorExists('[aria-labelledby="admin-modules-menu"] a[href="/pt_BR/admin/education"]');
        self::assertSelectorExists('[aria-labelledby="admin-modules-menu"] a[href="/pt_BR/admin/health"]');

        $client->request('GET', '/pt_BR/admin/education');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/pt_BR/admin/health');
        self::assertResponseIsSuccessful();
    }

    public function testManagerWithoutModulesDoesNotSeeModuleEntryAndCannotAccessModuleHubs(): void
    {
        $client = self::createClient();
        $manager = $this->createUser(User::ROLE_MANAGER);

        $client->loginUser($manager);
        $crawler = $client->request('GET', '/pt_BR/admin/gestor');

        self::assertResponseIsSuccessful();
        $menu = $crawler->filter('nav.app-navbar .navbar-nav > li > .nav-link')
            ->each(static fn ($item): string => trim($item->text()));
        self::assertSame(
            ['Dashboard', 'Gestão', 'Operacional', 'Configurações'],
            \array_slice($menu, 0, 4),
        );
        self::assertNotContains('Gestor', $menu);
        self::assertNotContains('Módulos', $menu);
        self::assertNotContains('Comunicados', $menu);
        self::assertNotContains('IA', $menu);
        self::assertSelectorNotExists('button#admin-modules-menu');
        self::assertSelectorNotExists('a[href="/pt_BR/admin/education"]');
        self::assertSelectorNotExists('a[href="/pt_BR/admin/health"]');

        $client->request('GET', '/pt_BR/admin/education');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/pt_BR/admin/health');
        self::assertResponseStatusCodeSame(403);
    }

    public function testRevokedModuleGrantRemovesMenuEntryAndDirectAccess(): void
    {
        $client = self::createClient();
        $admin = $this->createUser(User::ROLE_ADMIN);
        $manager = $this->createUser(User::ROLE_MANAGER);
        $organization = $this->createOrganization($admin);
        $grant = $this->grantModule($manager, $organization, 'health', $admin);

        $client->loginUser($manager);
        $client->request('GET', '/pt_BR/admin/gestor');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a.nav-link[href="/pt_BR/admin/health"]');

        /** @var AuthorizationGrantManager $grants */
        $grants = self::getContainer()->get(AuthorizationGrantManager::class);
        $grants->revoke($grant, $admin);

        $client->request('GET', '/pt_BR/admin/gestor');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="/pt_BR/admin/health"]');
        self::assertSelectorNotExists('button#admin-modules-menu');

        $client->request('GET', '/pt_BR/admin/health');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/pt_BR/admin/health/pacientes');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdministratorSeesBothModulesInDropdown(): void
    {
        $client = self::createClient();
        $admin = $this->createUser(User::ROLE_ADMIN);

        $client->loginUser($admin);
        $client->request('GET', '/pt_BR/admin/dashboard');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('button#admin-modules-menu[data-bs-toggle="dropdown"]');
        self::assertSelectorCount(2, '[aria-labelledby="admin-modules-menu"] a');
        self::assertSelectorExists('[aria-labelledby="admin-modules-menu"] a[href="/pt_BR/admin/education"]');
        self::assertSelectorExists('[aria-labelledby="admin-modules-menu"] a[href="/pt_BR/admin/health"]');

        $client->request('GET', '/pt_BR/admin/education');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/pt_BR/admin/health');
        self::assertResponseIsSuccessful();
    }

    public function testFinalUserCannotAccessAdministrativeModuleHubs(): void
    {
        $client = self::createClient();
        $user = $this->createUser(User::ROLE_USER);

        $client->loginUser($user);

        $client->request('GET', '/pt_BR/admin/gestor');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/pt_BR/admin/education');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/pt_BR/admin/health');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnonymousVisitorCannotAccessAdministrativeModuleHubs(): void
    {
        $client = self::createClient();

        $client->request('GET', '/pt_BR/admin/health');

        self::assertContains($client->getResponse()->getStatusCode(), [302, 401, 403]);
        self::assertSelectorNotExists('a[href="/pt_BR/admin/health"]');
    }

    private function createUser(string $role): User
    {
        $user = new User();
        $user->setUsername('nav_t_'.bin2hex(random_bytes(4)));
        $user->setFullName('Usuario Sintetico UI NAV');
        $user->setEmail($user->getUsername().'@example.test');
        $user->setPassword('unused');
        $user->setRoles([$role]);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }

    private function createOrganization(User $author): Organization
    {
        /** @var OrganizationManager $organizations */
        $organizations = self::getContainer()->get(OrganizationManager::class);
        $type = $organizations->createType('ui_nav_'.bin2hex(random_bytes(3)), 'Tipo sintetico UI NAV');

        return $organizations->create('Organizacao sintetica UI NAV', $type, null, $author);
    }

    private function grantModule(User $subject, Organization $organization, string $module, User $author): AuthorizationGrant
    {
        /** @var AuthorizationGrantManager $grants */
        $grants = self::getContainer()->get(AuthorizationGrantManager::class);

        return $grants->grant(
            $subject,
            $organization,
            ModuleAccessResolver::ACTION,
            $module,
            ModuleAccessResolver::RESOURCE,
            $author,
        );
    }
}
