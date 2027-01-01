<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\PublicContentRevision;
use App\Entity\User;
use App\Service\ErrorPagePublicContent;
use App\Service\PublicContentStore;
use App\Twig\ErrorPageExtension;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;

final class ErrorPagePublicContentTest extends WebTestCase
{
    public static function unauthorizedRoles(): iterable
    {
        yield 'gestor' => [User::ROLE_MANAGER];
        yield 'supervisor' => [User::ROLE_SUPERVISOR];
        yield 'tecnico operacional' => [User::ROLE_OPERATIONS_TECHNICIAN];
        yield 'usuario comum' => [User::ROLE_USER];
    }

    public function testErrorTemplatesRenderDefaultVeredasIdentityWithoutSensitiveLeakage(): void
    {
        $client = self::createClient(['debug' => false]);

        // Real HTTP 404 through Symfony ErrorController in non-debug mode
        $client->request('GET', '/pt_BR/rota-inexistente-issue-195');
        self::assertResponseStatusCodeSame(404);
        $html404 = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Página não encontrada', $html404);
        self::assertStringContainsString('404', $html404);
        self::assertStringContainsString('href="/pt_BR/"', $html404);
        self::assertStringContainsString('href="/pt_BR/modules"', $html404);
        self::assertStringContainsString('href="/pt_BR/login"', $html404);
        self::assertStringNotContainsString('show_source_code', $html404);
        self::assertStringNotContainsString('Stack Trace', $html404);
        self::assertStringNotContainsString('DATABASE_URL', $html404);

        // Real HTTP 403 for non-admin accessing admin-only route
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = $this->createUser($em, User::ROLE_USER);
        $client->loginUser($user);
        $client->request('GET', '/pt_BR/admin/layout/erros');
        self::assertResponseStatusCodeSame(403);
        $html403 = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Acesso não autorizado', $html403);
        self::assertStringContainsString('403', $html403);
        self::assertStringNotContainsString('show_source_code', $html403);
        self::assertStringNotContainsString('AccessDeniedException', $html403);

        // Direct template rendering for 500 and generic error (e.g. 503)
        /** @var Environment $twig */
        $twig = self::getContainer()->get(Environment::class);
        $html500 = $twig->render('bundles/TwigBundle/Exception/error500.html.twig', ['status_code' => 500]);
        self::assertStringContainsString('Instabilidade temporária no serviço', $html500);
        self::assertStringContainsString('500', $html500);
        self::assertStringNotContainsString('show_source_code', $html500);

        $html503 = $twig->render('bundles/TwigBundle/Exception/error.html.twig', ['status_code' => 503]);
        self::assertStringContainsString('Não foi possível concluir a solicitação', $html503);
        self::assertStringContainsString('503', $html503);
        self::assertStringNotContainsString('show_source_code', $html503);
    }

    public function testAdminCanPreviewValidatePublishToggleAndRestoreMunicipalErrorPages(): void
    {
        $client = self::createClient(['debug' => false]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $admin = $this->createUser($em, User::ROLE_ADMIN);
        $client->loginUser($admin);

        // Card is listed in Configurações -> Layout for ROLE_ADMIN
        $settingsCrawler = $client->request('GET', '/pt_BR/admin/configuracoes');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Páginas de erro (403, 404 e 500)', $settingsCrawler->text());

        $crawler = $client->request('GET', '/pt_BR/admin/layout/erros');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[aria-current="page"][href="/pt_BR/admin/layout/erros"]');
        $token = (string) $crawler->filter('input[name="_token"]')->first()->attr('value');

        // Reject invalid CSRF token
        $client->request('POST', '/pt_BR/admin/layout/erros', [
            '_token' => 'invalid-token',
            'action' => 'save',
        ]);
        self::assertResponseStatusCodeSame(403);

        // Reject invalid color, low contrast, unsafe javascript: URL, and incomplete custom link
        $basePayload = $this->validPayload($token);
        $invalidPayload = array_replace($basePayload, [
            'action' => 'save',
            'primary_color' => '#f8fafc', // low contrast against white
            'accent_color' => 'azul',
            'logo_url' => 'javascript:alert(1)',
            'support_url' => 'data:text/html,evil',
            'custom_link_label' => 'Portal Municipal',
            'custom_link_url' => '',
        ]);
        $client->request('POST', '/pt_BR/admin/layout/erros', $invalidPayload);
        self::assertResponseStatusCodeSame(422);
        $validationText = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('contraste mínimo WCAG AA', $validationText);
        self::assertStringContainsString('cor hexadecimal válida', $validationText);
        self::assertStringContainsString('URL relativa iniciada por', $validationText);
        self::assertStringContainsString('Informe a URL do link institucional adicional', $validationText);

        // Preview renders custom identity without publishing
        $previewPayload = array_replace($basePayload, [
            'action' => 'preview',
            'preview_status' => '404',
            'institution_name' => 'Prefeitura Preview <script>alert(1)</script>',
            'title_404' => 'Prévia 404 Municipal',
        ]);
        $client->request('POST', '/pt_BR/admin/layout/erros', $previewPayload);
        self::assertResponseIsSuccessful();
        $previewHtml = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Prévia sem publicação · HTTP 404', $previewHtml);
        self::assertStringContainsString('Prévia 404 Municipal', $previewHtml);
        self::assertStringNotContainsString('<script>alert(1)</script>', $previewHtml);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $previewHtml);

        // Confirm preview did NOT publish to real 404 page
        $client->request('GET', '/pt_BR/rota-inexistente-preview-check');
        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('Prévia 404 Municipal', (string) $client->getResponse()->getContent());

        // Publish valid municipal customization
        $client->request('POST', '/pt_BR/admin/layout/erros', array_replace($basePayload, ['action' => 'save']));
        self::assertResponseRedirects('/pt_BR/admin/layout/erros', 303);

        // Public 404 reflects municipal customization
        $client->request('GET', '/pt_BR/rota-inexistente-custom-check');
        self::assertResponseStatusCodeSame(404);
        $custom404 = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Prefeitura de Marizópolis', $custom404);
        self::assertStringContainsString('Endereço não localizado em Marizópolis', $custom404);
        self::assertStringContainsString('#1d4ed8', $custom404);
        self::assertStringContainsString('#047857', $custom404);
        self::assertStringContainsString('/images/brasao-marizopolis.png', $custom404);
        self::assertStringContainsString('ouvidoria@marizopolis.pb.gov.br', $custom404);
        self::assertStringContainsString('Portal de Marizópolis', $custom404);

        // Toggle off (enabled=0) restores VEREDAS default output without deleting saved customization
        $crawler = $client->request('GET', '/pt_BR/admin/layout/erros');
        $token = (string) $crawler->filter('input[name="_token"]')->first()->attr('value');
        $disabledPayload = array_replace($this->validPayload($token), [
            'action' => 'save',
            'enabled' => '0',
        ]);
        $client->request('POST', '/pt_BR/admin/layout/erros', $disabledPayload);
        self::assertResponseRedirects('/pt_BR/admin/layout/erros', 303);

        $client->request('GET', '/pt_BR/rota-inexistente-disabled-check');
        self::assertResponseStatusCodeSame(404);
        $fallback404 = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Página não encontrada', $fallback404);
        self::assertStringNotContainsString('Endereço não localizado em Marizópolis', $fallback404);

        // Restore requires explicit confirmation
        $crawler = $client->request('GET', '/pt_BR/admin/layout/erros');
        $token = (string) $crawler->filter('input[name="_token"]')->first()->attr('value');
        $client->request('POST', '/pt_BR/admin/layout/erros', [
            '_token' => $token,
            'action' => 'restore',
        ]);
        self::assertResponseStatusCodeSame(422);

        // Restore with confirmation succeeds and records audit revision
        $client->request('POST', '/pt_BR/admin/layout/erros', [
            '_token' => $token,
            'action' => 'restore',
            'confirm_restore' => '1',
        ]);
        self::assertResponseRedirects('/pt_BR/admin/layout/erros', 303);

        $afterRestore = $client->request('GET', '/pt_BR/admin/layout/erros');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Restauração', $afterRestore->text());
        self::assertStringContainsString($admin->getUserIdentifier(), $afterRestore->text());
    }

    public function testCorruptedStoredDataAndDatabaseFailureFallbackSafelyToVeredasDefault(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);

        // Persist corrupted/unsafe values directly in DB to simulate malformed stored config
        $em->persist(new PublicContentRevision(
            ErrorPagePublicContent::PAGE,
            ErrorPagePublicContent::LOCALE,
            [
                'enabled' => '1',
                'primary_color' => '#ffffff', // invalid low contrast
                'accent_color' => 'javascript:bad',
                'logo_url' => 'javascript:alert(1)',
                'support_url' => 'http://insecure.example',
                'title_500' => '',
            ],
            'corrupted-test',
        ));
        $em->flush();

        /** @var ErrorPagePublicContent $service */
        $service = self::getContainer()->get(ErrorPagePublicContent::class);
        $resolved = $service->resolveForStatus(500, 'pt_BR');
        self::assertSame(ErrorPagePublicContent::DEFAULT_PRIMARY_COLOR, $resolved['primary_color']);
        self::assertSame(ErrorPagePublicContent::DEFAULT_ACCENT_COLOR, $resolved['accent_color']);
        self::assertSame('', $resolved['logo_url']);
        self::assertSame('', $resolved['support_url']);
        self::assertSame(ErrorPagePublicContent::FIELDS['title_500']['default'], $resolved['title']);

        // Simulate total database failure during 500 rendering
        $brokenEm = $this->createMock(EntityManagerInterface::class);
        $brokenEm->method('getRepository')->willThrowException(new \RuntimeException('Database unavailable'));

        $resilientService = new ErrorPagePublicContent(new PublicContentStore($brokenEm));
        $extension = new ErrorPageExtension($resilientService);
        $fallback500 = $extension->resolveErrorPage(500, 'pt_BR');

        self::assertSame(500, $fallback500['status_code']);
        self::assertFalse($fallback500['customized']);
        self::assertSame('VEREDAS', $fallback500['institution_name']);
        self::assertSame(ErrorPagePublicContent::DEFAULT_PRIMARY_COLOR, $fallback500['primary_color']);
        self::assertSame(ErrorPagePublicContent::FIELDS['title_500']['default'], $fallback500['title']);
    }

    #[DataProvider('unauthorizedRoles')]
    public function testNonAdminRolesCannotAccessErrorPagesEditor(string $role): void
    {
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = $this->createUser($em, $role);
        $client->loginUser($user);

        $client->request('GET', '/pt_BR/admin/layout/erros');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/pt_BR/admin/layout/erros');
        self::assertResponseRedirects('/pt_BR/login');
    }

    private function createUser(EntityManagerInterface $em, string $role): User
    {
        $user = new User();
        $user->setUsername('err_'.bin2hex(random_bytes(4)));
        $user->setFullName('Usuario Teste Erros');
        $user->setEmail($user->getUsername().'@example.test');
        $user->setPassword('unused');
        $user->setRoles([$role]);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private function validPayload(string $token): array
    {
        return [
            '_token' => $token,
            'enabled' => '1',
            'institution_name' => 'Prefeitura de Marizópolis',
            'logo_url' => '/images/brasao-marizopolis.png',
            'illustration_url' => '/images/ilustracao-marizopolis.svg',
            'primary_color' => '#1d4ed8',
            'accent_color' => '#047857',
            'support_contact' => 'ouvidoria@marizopolis.pb.gov.br · (83) 3525-0000',
            'support_url' => 'mailto:ouvidoria@marizopolis.pb.gov.br',
            'custom_link_label' => 'Portal de Marizópolis',
            'custom_link_url' => 'https://marizopolis.pb.gov.br',
            'title_403' => 'Acesso restrito em Marizópolis',
            'message_403' => 'Solicite liberação junto à secretaria responsável.',
            'title_404' => 'Endereço não localizado em Marizópolis',
            'message_404' => 'Verifique o endereço digitado ou retorne ao início.',
            'title_500' => 'Serviço municipal temporariamente indisponível',
            'message_500' => 'Nossa equipe já foi acionada. Tente novamente em instantes.',
            'title_generic' => 'Não foi possível concluir seu pedido',
            'message_generic' => 'Tente novamente em alguns instantes.',
        ];
    }
}
