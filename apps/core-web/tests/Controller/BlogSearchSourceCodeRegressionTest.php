<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Post;
use App\Entity\User;
use App\Repository\PostRepository;
use App\Repository\UserRepository;
use App\Twig\SourceCodeExtension;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\ErrorHandler\ErrorRenderer\FileLinkFormatter;
use Twig\Environment;

final class BlogSearchSourceCodeRegressionTest extends WebTestCase
{
    public function testPublicSearchWorksAndExcludesSourceCodeBlockWhilePreservingAboutCard(): void
    {
        $client = self::createClient();

        // T01 & T03 & T04: Public search loads unauthenticated, keeps "Sobre o Core Web", has zero source-code UI
        $crawler = $client->request('GET', '/pt_BR/blog/search');
        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();

        self::assertSelectorExists('input[type="search"], input[name="q"], input.search-field');
        self::assertStringContainsString('Sobre o Core Web', $html);
        self::assertSelectorNotExists('#sourceCodeModal');
        self::assertSelectorNotExists('.source-code');
        self::assertStringNotContainsString('Mostrar o código', $html);
        self::assertStringNotContainsString('Código fonte utilizado para renderizar esta página', $html);
        self::assertStringNotContainsString('BlogController.php', $html);

        // T01: Valid search query returns results without exposing source code
        /** @var PostRepository $posts */
        $posts = self::getContainer()->get(PostRepository::class);
        $samplePost = $posts->findOneBy([]);
        self::assertInstanceOf(Post::class, $samplePost);
        $queryWord = explode(' ', trim((string) $samplePost->getTitle()))[0];

        $client->request('GET', '/pt_BR/blog/search', ['q' => $queryWord]);
        self::assertResponseIsSuccessful();
        $searchHtml = (string) $client->getResponse()->getContent();
        self::assertStringContainsString((string) $samplePost->getTitle(), $searchHtml);
        self::assertSelectorNotExists('#sourceCodeModal');
        self::assertStringNotContainsString('Mostrar o código', $searchHtml);

        // T02: Search with no matching results returns 200 and keeps navigation intact
        $client->request('GET', '/pt_BR/blog/search', ['q' => 'termo-inexistente-issue-160-xyz']);
        self::assertResponseIsSuccessful();
        $emptyHtml = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Sobre o Core Web', $emptyHtml);
        self::assertSelectorNotExists('#sourceCodeModal');

        // Public post detail also has no source-code exposure
        $client->request('GET', sprintf('/pt_BR/blog/posts/%s', $samplePost->getSlug()));
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#sourceCodeModal');
        self::assertStringNotContainsString('Mostrar o código', (string) $client->getResponse()->getContent());
    }

    public function testAuthenticatedUserAndAdminBlogScreensExcludeSourceCodeBlock(): void
    {
        $client = self::createClient();
        /** @var UserRepository $users */
        $users = self::getContainer()->get(UserRepository::class);
        $admin = $users->findOneBy(['username' => 'jane_admin']);
        self::assertInstanceOf(User::class, $admin);
        $client->loginUser($admin);

        foreach (['/pt_BR/profile/edit', '/pt_BR/profile/change-password', '/pt_BR/admin/post/'] as $path) {
            $client->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('#sourceCodeModal');
            self::assertSelectorNotExists('.source-code');
            self::assertStringNotContainsString('Mostrar o código', (string) $client->getResponse()->getContent());
        }
    }

    public function testSourceCodeExtensionBlocksRenderingInPublishedAndNonDevEnvironments(): void
    {
        self::bootKernel();
        /** @var Environment $twig */
        $twig = self::getContainer()->get(Environment::class);
        $formatter = new FileLinkFormatter();
        $projectDir = (string) self::getContainer()->getParameter('kernel.project_dir');

        // T05: prod + debug=false must never render source code or file links
        $prodExt = new SourceCodeExtension($formatter, $projectDir, 'prod', false);
        self::assertFalse($prodExt->isEnabled());
        $prodExt->setController(static fn () => null);
        self::assertSame('', $prodExt->showSourceCode($twig, 'blog/search.html.twig'));
        self::assertSame('', $prodExt->linkSourceFile($twig, __FILE__, 1));

        // prod + debug=true still disabled (only local dev + debug=true is allowed)
        $prodDebugExt = new SourceCodeExtension($formatter, $projectDir, 'prod', true);
        self::assertFalse($prodDebugExt->isEnabled());
        self::assertSame('', $prodDebugExt->showSourceCode($twig, 'blog/search.html.twig'));

        // dev + debug=false disabled
        $devNoDebugExt = new SourceCodeExtension($formatter, $projectDir, 'dev', false);
        self::assertFalse($devNoDebugExt->isEnabled());
        self::assertSame('', $devNoDebugExt->showSourceCode($twig, 'blog/search.html.twig'));

        // dev + debug=true allowed for local development tooling
        $devExt = new SourceCodeExtension($formatter, $projectDir, 'dev', true);
        self::assertTrue($devExt->isEnabled());
    }
}
