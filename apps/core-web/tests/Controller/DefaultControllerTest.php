<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Controller;

use App\Entity\Post;
use App\Repository\UserRepository;
use Doctrine\Bundle\DoctrineBundle\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\UX\Icons\IconFactory;
use Symfony\UX\Icons\IconRenderer;
use Symfony\UX\Icons\Registry\LocalSvgIconRegistry;

/**
 * Functional test that implements a "smoke test" of all the public and secure
 * URLs of the application.
 * See https://symfony.com/doc/current/best_practices.html#smoke-test-your-urls.
 *
 * Execute the application tests using this command (requires PHPUnit to be installed):
 *
 *     $ cd your-symfony-project/
 *     $ ./vendor/bin/phpunit
 */
final class DefaultControllerTest extends WebTestCase
{
    /**
     * PHPUnit's data providers allow to execute the same tests repeated times
     * using a different set of data each time.
     * See https://symfony.com/doc/current/testing.html#testing-against-different-sets-of-data.
     */
    #[DataProvider('getPublicUrls')]
    public function testPublicUrls(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        $this->assertResponseIsSuccessful(\sprintf('The %s public URL loads correctly.', $url));
        self::assertSelectorExists('body.app-shell > .body-container.container-fluid');
        self::assertSelectorNotExists('body.app-shell > .body-container.container-xl');
        if ('/pt_BR/login' === $url) {
            self::assertSelectorExists('header .app-navbar > .container-fluid');
            self::assertSelectorExists('footer > .container-fluid');
            self::assertSelectorExists('#main.col-12');
            self::assertSelectorNotExists('#sidebar');
        }
    }

    public function testAdminShellUsesFluidWidthWithoutEmptySidebar(): void
    {
        $client = static::createClient();
        $admin = self::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertNotNull($admin);
        $client->loginUser($admin);

        $client->request('GET', '/pt_BR/admin/dashboard');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('header .app-navbar > .container-fluid');
        self::assertSelectorExists('body.app-shell > .body-container.container-fluid');
        self::assertSelectorExists('footer > .container-fluid');
        self::assertSelectorExists('#main.col-12');
        self::assertSelectorNotExists('#sidebar');

        $client->request('GET', '/pt_BR/admin/base-operacional/gestores');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.body-container.container-fluid');
        self::assertSelectorExists('#main.col-lg-8');
        self::assertSelectorExists('#sidebar .sidebar-card');
        self::assertSelectorExists('button[data-sidebar-toggle][aria-controls="sidebar"][aria-expanded="true"]');
        self::assertSelectorExists('.registry-filters #registry-search');
        self::assertSelectorExists('.table-responsive[tabindex="0"] table');

        $client->request('GET', '/pt_BR/admin/base-operacional/gestores/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-sidebar-toggle]');
    }

    public function testLoginIconsAreAvailableLocally(): void
    {
        $client = static::createClient();
        $registry = new LocalSvgIconRegistry(new IconFactory(), $client->getKernel()->getProjectDir().'/assets/icons');

        foreach (['home', 'category', 'search', 'login', 'world', 'brand-github', 'rss', 'lock', 'eye', 'arrow-left'] as $icon) {
            self::assertTrue($registry->has('tabler:'.$icon), \sprintf('Missing local icon: %s', $icon));
        }

        $renderer = new IconRenderer($registry, ['fill' => 'currentColor']);
        foreach (['category', 'brand-github'] as $icon) {
            $document = new \DOMDocument();
            self::assertTrue($document->loadXML($renderer->renderIcon('tabler:'.$icon)));
            $group = $document->getElementsByTagName('g')->item(0);
            self::assertInstanceOf(\DOMElement::class, $group);
            self::assertSame('none', $group->getAttribute('fill'));
        }

        $client->request('GET', '/pt_BR/login');

        self::assertResponseIsSuccessful();
    }

    /**
     * A good practice for such tests is to not use the service container, to make
     * them more robust. However, in this example we must access to the container
     * to get the entity manager and make a database query. The reason is that
     * blog post fixtures are randomly generated and there's no guarantee that
     * a given blog post slug will be available.
     *
     * You can also write integration tests to verify the logic of your services.
     * See https://symfony.com/doc/current/testing.html#integration-tests
     */
    public function testPublicBlogPost(): void
    {
        $client = static::createClient();

        // the service container is always available via the test client
        /** @var Registry $registry */
        $registry = $client->getContainer()->get('doctrine');

        /** @var Post $blogPost */
        $blogPost = $registry->getRepository(Post::class)->find(1);

        $client->request('GET', \sprintf('/pt_BR/blog/posts/%s', $blogPost->getSlug()));
        $this->assertResponseIsSuccessful();
    }

    /**
     * The application contains a lot of secure URLs which shouldn't be
     * publicly accessible. This tests ensures that whenever a user tries to
     * access one of those pages, a redirection to the login form is performed.
     */
    #[DataProvider('getSecureUrls')]
    public function testSecureUrls(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        $this->assertResponseRedirects(
            'http://localhost/pt_BR/login',
            Response::HTTP_FOUND,
            \sprintf('The %s secure URL redirects to the login form.', $url)
        );
    }

    public static function getPublicUrls(): \Generator
    {
        yield ['/pt_BR'];
        yield ['/en'];
        yield ['/pt_BR/blog/'];
        yield ['/pt_BR/login'];
    }

    public function testRootUsesDefaultLocaleRegardlessOfBrowserLanguage(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        $this->assertResponseIsSuccessful();
        self::assertSame('pt-BR', $crawler->filter('html')->attr('lang'));
    }

    #[DataProvider('getFrameworkRoutes')]
    public function testFrameworkMetadata(string $url, string $framework): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $response = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($framework, $response['framework'] ?? null);
    }

    public static function getFrameworkRoutes(): iterable
    {
        yield ['/health', 'symfony'];
        yield ['/api/v1/health', 'symfony'];
        yield ['/api/v1/meta', 'Symfony'];
    }

    public static function getSecureUrls(): \Generator
    {
        yield ['/pt_BR/admin/post/'];
        yield ['/pt_BR/admin/post/new'];
        yield ['/pt_BR/admin/post/1'];
        yield ['/pt_BR/admin/post/1/edit'];
    }
}
