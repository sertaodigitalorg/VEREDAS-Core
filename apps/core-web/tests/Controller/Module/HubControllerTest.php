<?php

namespace App\Tests\Controller\Module;

use App\Entity\PublicContentRevision;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\HubPublicContent;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[BackupGlobals(true)]
final class HubControllerTest extends WebTestCase
{
    public static function layoutEditors(): iterable
    {
        yield 'administrador' => [User::ROLE_ADMIN];
        yield 'gestor' => [User::ROLE_MANAGER];
        yield 'time técnico' => [User::ROLE_OPERATIONS_TECHNICIAN];
    }

    #[DataProvider('layoutEditors')]
    public function testLayoutNavigationKeepsHubAndExistingAdministrativeMenus(string $role): void
    {
        $client = self::createClient();
        $user = self::getContainer()->get(UserRepository::class)->findOneByUsername('john_user');
        self::assertNotNull($user);
        $user->setRoles([$role]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $client->loginUser($user);

        $page = $client->request('GET', '/pt_BR/admin/layout/mural');
        self::assertResponseIsSuccessful();
        $client->click($page->filter('nav[aria-label="Páginas da gestão de layout"] a[href="/pt_BR/admin/layout/hub"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#admin-settings-menu.active');
        self::assertSelectorExists('[aria-labelledby="admin-settings-menu"] a[href="/pt_BR/admin/layout/mural"][aria-current="true"]');
        self::assertSelectorExists('nav[aria-label="Páginas da gestão de layout"] a[href="/pt_BR/admin/layout/hub"][aria-current="page"]');

        if (User::ROLE_ADMIN === $role) {
            self::assertSelectorExists('#admin-management-menu');
            self::assertSelectorExists('#admin-modules-menu');
            self::assertSelectorExists('[aria-labelledby="admin-settings-menu"] a[href="/pt_BR/admin/driver-login-branding"]');
            self::assertSelectorExists('[aria-labelledby="admin-settings-menu"] a[href="/pt_BR/admin/supervisor-login-branding"]');
        } else {
            self::assertSelectorNotExists('#admin-management-menu, #admin-modules-menu');
            self::assertSelectorNotExists('[aria-labelledby="admin-settings-menu"] a[href="/pt_BR/admin/driver-login-branding"], [aria-labelledby="admin-settings-menu"] a[href="/pt_BR/admin/supervisor-login-branding"]');
        }

        $client->click($client->getCrawler()->filter('nav[aria-label="Páginas da gestão de layout"] a[href="/pt_BR/admin/layout/mural"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('nav[aria-label="Páginas da gestão de layout"] a[href="/pt_BR/admin/layout/mural"][aria-current="page"]');
    }

    public function testSupervisorAndVisitorCannotAccessHubEditor(): void
    {
        $client = self::createClient();
        $client->request('GET', '/pt_BR/admin/layout/hub');
        self::assertResponseRedirects('http://localhost/pt_BR/login');

        $user = self::getContainer()->get(UserRepository::class)->findOneByUsername('john_user');
        self::assertNotNull($user);
        $user->setRoles([User::ROLE_SUPERVISOR]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $client->loginUser($user);
        foreach (['GET', 'POST'] as $method) {
            $client->request($method, '/pt_BR/admin/layout/hub', ['action' => 'save']);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public static function configurations(): iterable
    {
        yield 'local usual ports' => [true, 'http://localhost:4401', 'http://localhost:4402', 'http://localhost:4403', 'http://localhost:4405'];
        yield 'public subdomains and base path' => [false, '/pwa/aluno/', 'https://motorista.example.org/base/', 'https://supervisor.example.org/', 'https://gestor.example.org/portal/'];
    }

    #[DataProvider('configurations')]
    public function testHubKeepsModuleRoutesAndUsesConfiguredPublicLinks(bool $local, string $aluno, string $driver, string $supervisor, string $manager): void
    {
        foreach ([
            'PUBLIC_PWA_ALLOW_LOCAL' => $local ? '1' : '0',
            'PUBLIC_PWA_STUDENT_URL' => $aluno,
            'PUBLIC_PWA_DRIVER_URL' => $driver,
            'PUBLIC_PWA_SUPERVISOR_URL' => $supervisor,
            'PUBLIC_PWA_MANAGER_URL' => $manager,
        ] as $key => $value) {
            $_SERVER[$key] = $_ENV[$key] = $value;
        }
        $client = self::createClient();
        $crawler = $client->request('GET', '/pt_BR/modules');
        self::assertResponseIsSuccessful();
        foreach (['student' => $aluno, 'driver' => $driver, 'supervisor' => $supervisor, 'manager' => $manager] as $key => $url) {
            self::assertSame($url, $crawler->filter('#hub-card-'.$key.' a')->attr('href'));
        }
        self::assertSame('/pt_BR/modules/education', $crawler->filter('#hub-card-education a')->attr('href'));
        self::assertSame('/pt_BR/modules/health', $crawler->filter('#hub-card-health a')->attr('href'));
    }

    public function testPublicHubFailsClosedWithInvalidOrMissingPublicUrls(): void
    {
        foreach (['ALLOW_LOCAL' => '0', 'STUDENT_URL' => '', 'DRIVER_URL' => 'http://localhost:4402', 'SUPERVISOR_URL' => 'https://pwa-supervisor', 'MANAGER_URL' => '//localhost:4405'] as $key => $value) {
            $_SERVER['PUBLIC_PWA_'.$key] = $_ENV['PUBLIC_PWA_'.$key] = $value;
        }
        $client = self::createClient();
        $client->request('GET', '/pt_BR/modules');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#hub-channels a');
        self::assertSelectorCount(4, '#hub-channels .empty-state-card');
        self::assertSelectorCount(2, '#sidebar .sidebar-card');
    }

    public function testEditorsPreviewPublishReorderHideRestoreAndReplaceImage(): void
    {
        $_SERVER['PUBLIC_PWA_MANAGER_URL'] = $_ENV['PUBLIC_PWA_MANAGER_URL'] = '/canais/gestor/';
        $client = self::createClient();
        $editor = '/pt_BR/admin/layout/hub';
        $public = '/pt_BR/modules';
        $user = self::getContainer()->get(UserRepository::class)->findOneByUsername('john_user');
        self::assertNotNull($user);
        $client->loginUser($user);
        $client->request('GET', $editor);
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', $editor, ['action' => 'save']);
        self::assertResponseStatusCodeSame(403);

        foreach ([User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_OPERATIONS_TECHNICIAN] as $role) {
            $entityManager = self::getContainer()->get(EntityManagerInterface::class);
            $user = $entityManager->getRepository(User::class)->findOneBy(['username' => 'john_user']);
            $user->setRoles([$role]);
            $entityManager->flush();
            $client->loginUser($user);
            $page = $client->request('GET', $editor);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('nav[aria-label="Páginas da gestão de layout"] [aria-current="page"]');

            $form = $page->selectButton('Visualizar prévia')->form();
            $input = $form->getPhpValues();
            $input['title'] = 'Hub municipal de teste';
            $input['quickText'] = '<em>Texto lateral</em>';
            $input['imageAlt'] = 'Marca municipal de teste';
            $input['educationTitle'] = 'Transporte escolar municipal';
            $input['modulesPosition'] = '2';
            $input['channelsPosition'] = '1';
            $input['healthPosition'] = '1';
            $input['educationPosition'] = '2';
            $input['managerPosition'] = '1';
            $input['studentPosition'] = '4';
            unset($input['studentVisible']);
            $icon = dirname(__DIR__, 3).'/public/install-icons/veredas-192.png';
            $invalid = new UploadedFile(__FILE__, 'invalido.png', 'image/png', null, true);
            $client->request('POST', $editor, $input, ['image' => $invalid]);
            self::assertResponseStatusCodeSame(422);
            $client->request('POST', $editor, array_replace($input, ['modulesPosition' => '1']));
            self::assertResponseStatusCodeSame(422);

            $client->request('POST', $editor, $input, ['image' => new UploadedFile($icon, 'marca.png', 'image/png', null, true)]);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('[aria-label="Prévia do Hub"] h1', $input['title']);
            self::assertSelectorExists('[aria-label="Prévia do Hub"] img[alt="Marca municipal de teste"]');
            self::assertSelectorNotExists('[aria-label="Prévia do Hub"] #hub-card-student');
            $draft = $client->getCrawler()->filter('input[name="imageDraft"]')->attr('value');
            $client->request('GET', $public);
            self::assertSelectorTextContains('h1', 'Hub de Módulos');
            self::assertSelectorExists('#hub-card-student');

            $input['action'] = 'save';
            $input['imageDraft'] = $draft;
            $client->request('POST', $editor, $input);
            self::assertResponseRedirects($editor, 303);
            $publicPage = $client->request('GET', $public);
            self::assertSelectorTextContains('h1', $input['title']);
            self::assertSelectorExists('#main img[alt="Marca municipal de teste"]');
            self::assertSelectorNotExists('#hub-card-student, #sidebar em');
            self::assertSelectorTextContains('#sidebar', $input['quickText']);
            self::assertSame('hub-channels', $publicPage->filter('#main section')->first()->attr('id'));
            self::assertSame('hub-card-health', $publicPage->filter('#hub-modules article')->first()->attr('id'));
            self::assertSame('hub-card-manager', $publicPage->filter('#hub-channels article')->first()->attr('id'));
            self::assertSame('/canais/gestor/', $publicPage->filter('#hub-card-manager a')->attr('href'));
            self::assertSelectorTextContains('#hub-card-education h3', $input['educationTitle']);
            $client->request('GET', '/en/modules');
            self::assertSelectorTextContains('h1', 'Hub de Módulos');

            $input['imageDraft'] = '';
            $replacement = dirname(__DIR__, 3).'/public/install-icons/veredas-512.png';
            $input['imageAlt'] = 'Nova marca municipal';
            $client->request('POST', $editor, $input, ['image' => new UploadedFile($replacement, 'nova-marca.png', 'image/png', null, true)]);
            self::assertResponseRedirects($editor, 303);
            $client->request('GET', $public);
            self::assertSelectorExists('#main img[alt="Nova marca municipal"]');

            $input['studentVisible'] = '1';
            $input['removeImage'] = '1';
            unset($input['educationVisible'], $input['healthVisible']);
            $client->request('POST', $editor, $input);
            self::assertResponseRedirects($editor, 303);
            $client->request('GET', $public);
            self::assertSelectorExists('#hub-card-student');
            self::assertSelectorNotExists('#main img, #hub-modules article');
            self::assertSelectorTextContains('#hub-modules', 'Nenhum cartão disponível');

            $client->request('POST', $editor, ['_token' => $input['_token'], 'action' => 'restore']);
            self::assertResponseStatusCodeSame(422);
            $client->request('POST', $editor, ['_token' => $input['_token'], 'action' => 'restore', 'confirm_restore' => '1']);
            self::assertResponseRedirects($editor, 303);
            $client->request('GET', $public);
            self::assertSelectorTextContains('h1', 'Hub de Módulos');
            self::assertSelectorExists('#hub-card-student, #hub-card-education');
            $revision = self::getContainer()->get(EntityManagerInterface::class)
                ->getRepository(PublicContentRevision::class)->findOneBy(['pageKey' => HubPublicContent::PAGE], ['id' => 'DESC']);
            self::assertSame('john_user', $revision->getAuthor());
            self::assertNull($revision->getContent());

            $client->request('GET', $editor.'?lang=en');
            $english = $client->getCrawler()->selectButton('Salvar e publicar')->form()->getPhpValues();
            $english['title'] = 'Municipal services';
            $client->request('POST', $editor.'?lang=en', $english);
            self::assertResponseRedirects($editor.'?lang=en', 303);
            $client->request('GET', '/en/modules');
            self::assertSelectorTextContains('h1', 'Municipal services');
            $client->request('GET', $public);
            self::assertSelectorTextContains('h1', 'Hub de Módulos');
            $client->request('POST', $editor.'?lang=en', ['_token' => $english['_token'], 'action' => 'restore', 'confirm_restore' => '1']);
            self::assertResponseRedirects($editor.'?lang=en', 303);
        }
    }
}
