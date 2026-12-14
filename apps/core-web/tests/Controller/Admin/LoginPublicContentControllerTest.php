<?php

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class LoginPublicContentControllerTest extends WebTestCase
{
    private const ONE_PIXEL_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    public static function editorRoles(): iterable
    {
        yield 'administrador' => [User::ROLE_ADMIN];
        yield 'gestor' => [User::ROLE_MANAGER];
        yield 'time tecnico' => [User::ROLE_OPERATIONS_TECHNICIAN];
    }

    public static function unauthorizedRoles(): iterable
    {
        yield 'supervisor' => [User::ROLE_SUPERVISOR];
        yield 'usuario comum' => [User::ROLE_USER];
    }

    #[DataProvider('editorRoles')]
    public function testAuthorizedRolesCanPreviewPublishHideAndRestoreLoginLayout(string $role): void
    {
        $client = self::createClient();
        $editor = new User();
        $editor->setUsername('login_ed_'.bin2hex(random_bytes(4)));
        $editor->setFullName('Editor Login');
        $editor->setEmail($editor->getUsername().'@example.test');
        $editor->setPassword('unused');
        $editor->setRoles([$role]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($editor);
        $em->flush();

        // Default login page has manifest, safe side block, and zero credentials
        $login = $client->request('GET', '/pt_BR/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('link[rel="manifest"][href="/admin.webmanifest"]');
        self::assertSelectorTextContains('aside .login-institutional-content', 'Bem-vindo ao VEREDAS');
        self::assertStringNotContainsString('kitten', $login->text());

        $client->loginUser($editor);
        $crawler = $client->request('GET', '/pt_BR/admin/layout/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[aria-current="page"][href="/pt_BR/admin/layout/login"]');
        $token = $crawler->filter('input[name="_token"]')->first()->attr('value');

        // Reject unsafe HTML (XSS / injected form) with 422
        $client->request('POST', '/pt_BR/admin/layout/login', [
            '_token' => $token,
            'action' => 'save',
            'logoMode' => 'default',
            'imageAlt' => 'Logo VEREDAS',
            'showSideBlock' => '1',
            'sideTitle' => 'Aviso',
            'sideHtml' => '<p>Oi</p><form><input name="pass"></form>',
        ]);
        self::assertResponseStatusCodeSame(422);

        // Upload valid municipal logo + publish safe HTML
        $tmpPng = tempnam(sys_get_temp_dir(), 'veredas_logo_');
        self::assertNotFalse($tmpPng);
        file_put_contents($tmpPng, base64_decode(self::ONE_PIXEL_PNG_BASE64, true));
        $upload = new UploadedFile($tmpPng, 'municipal.png', 'image/png', null, true);

        $client->request('POST', '/pt_BR/admin/layout/login', [
            '_token' => $token,
            'action' => 'save',
            'logoMode' => 'municipal',
            'imageAlt' => 'Brasao Municipal de Teste',
            'showSideBlock' => '1',
            'sideTitle' => 'Atendimento Municipal',
            'sideHtml' => '<h2>Canal Oficial</h2><p>Procure a <strong>Secretaria</strong> ou <a href="https://veredas.example.org/suporte">Suporte</a>.</p>',
        ], ['image' => $upload]);
        @unlink($tmpPng);
        self::assertResponseRedirects('/pt_BR/admin/layout/login', 303);

        // Logout and verify public login reflects municipal logo and custom side content
        $client->restart();
        $client->request('GET', '/pt_BR/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('img.login-brand-logo[alt="Brasao Municipal de Teste"]');
        self::assertSelectorTextContains('aside .section-heading-eyebrow', 'Atendimento Municipal');
        self::assertSelectorTextContains('aside .login-institutional-content h2', 'Canal Oficial');
        self::assertSelectorExists('aside .login-institutional-content a[rel="noopener noreferrer"]');

        // Hide side block & then restore defaults
        $client->loginUser($editor);
        $crawler = $client->request('GET', '/pt_BR/admin/layout/login');
        $token = $crawler->filter('input[name="_token"]')->first()->attr('value');
        $client->request('POST', '/pt_BR/admin/layout/login', [
            '_token' => $token,
            'action' => 'save',
            'logoMode' => 'default',
            'imageAlt' => 'Logo VEREDAS',
            'showSideBlock' => '0',
            'sideTitle' => 'Atendimento Municipal',
            'sideHtml' => '<p>Oculto</p>',
        ]);
        self::assertResponseRedirects('/pt_BR/admin/layout/login', 303);

        $client->restart();
        $client->request('GET', '/pt_BR/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('aside .login-institutional-content');
        self::assertSelectorExists('input#username');

        // Restore defaults
        $client->loginUser($editor);
        $crawler = $client->request('GET', '/pt_BR/admin/layout/login');
        $token = $crawler->filter('input[name="_token"]')->first()->attr('value');
        $client->request('POST', '/pt_BR/admin/layout/login', [
            '_token' => $token,
            'action' => 'restore',
            'confirm_restore' => '1',
        ]);
        self::assertResponseRedirects('/pt_BR/admin/layout/login', 303);
        $client->request('GET', '/pt_BR/admin/layout/login');
        self::assertSelectorTextContains('section.content-card li:first-child', $editor->getUserIdentifier().' · Restauração');
    }

    #[DataProvider('unauthorizedRoles')]
    public function testUnauthorizedRolesReceive403(string $role): void
    {
        $client = self::createClient();
        $user = self::getContainer()->get(UserRepository::class)->findOneByUsername('john_user');
        self::assertNotNull($user);
        $user->setRoles([$role]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->loginUser($user);
        $client->request('GET', '/pt_BR/admin/layout/login');
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/pt_BR/admin/layout/login', ['action' => 'save']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnonymousVisitorRedirectsToLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/pt_BR/admin/layout/login');
        self::assertResponseRedirects('http://localhost/pt_BR/login');
    }
}
