<?php

namespace App\Tests\Controller;

use App\Entity\Post;
use App\Entity\PublicContentRevision;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\BlogPublicContent;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class BlogPublicContentTest extends WebTestCase
{
    public function testPublicMuralKeepsItsEmptyStateAndNavigation(): void
    {
        $client = self::createClient();
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $author = self::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertNotNull($author);
        $manager->createQuery('UPDATE '.Post::class.' p SET p.publishedAt = :future')
            ->setParameter('future', new \DateTimeImmutable('+1 year'))
            ->execute();
        $post = new Post();
        $post->setAuthor($author);
        $post->setTitle('Comunicado sintético');
        $post->setSlug('comunicado-sintetico');
        $post->setSummary('Resumo sintético do comunicado.');
        $post->setContent('Conteúdo de teste do comunicado.');
        $post->setPublishedAt(new \DateTimeImmutable('-1 day'));
        $manager->persist($post);
        $manager->flush();

        $list = $client->request('GET', '/pt_BR/blog/');
        self::assertSelectorTextContains('article.post-card h2', 'Comunicado sintético');
        $client->click($list->selectLink('Comunicado sintético')->link());
        self::assertSelectorTextContains('h1', 'Comunicado sintético');
        $feed = $client->request('GET', '/pt_BR/blog/rss.xml');
        self::assertResponseHeaderSame('Content-Type', 'text/xml; charset=UTF-8');
        self::assertSame('Comunicado sintético', $feed->filter('item title')->text());

        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $manager->createQuery('UPDATE '.Post::class.' p SET p.publishedAt = :future')
            ->setParameter('future', new \DateTimeImmutable('+1 year'))
            ->execute();

        $page = $client->request('GET', '/pt_BR/blog/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Comunicados e atualizações');
        self::assertSelectorTextContains('.section-heading-subtitle', 'notícias operacionais');
        self::assertSelectorTextContains('#sidebar', 'Leitura rápida');
        self::assertSelectorTextContains('#sidebar', 'sincronização com os nós Edge');
        self::assertSelectorExists('.empty-state-card');
        self::assertSelectorNotExists('article.post-card');
        self::assertSelectorExists('a[href="/pt_BR/login"]');
        self::assertSelectorExists('a[href="/pt_BR/modules"]');
        $client->click($page->filter('#sidebar a[href="/pt_BR/blog/rss.xml"]')->link());
        self::assertResponseHeaderSame('Content-Type', 'text/xml; charset=UTF-8');
    }

    public static function editorRoles(): iterable
    {
        yield 'administrador' => [User::ROLE_ADMIN];
        yield 'gestor' => [User::ROLE_MANAGER];
        yield 'time técnico operacional' => [User::ROLE_OPERATIONS_TECHNICIAN];
    }

    public static function unauthorizedRoles(): iterable
    {
        yield 'usuário comum' => [User::ROLE_USER];
        yield 'supervisor' => [User::ROLE_SUPERVISOR];
    }

    #[DataProvider('editorRoles')]
    public function testLayoutNavigationRespectsExistingPermissions(string $role): void
    {
        $client = self::createClient();
        $editor = new User();
        $editor->setUsername('nav_'.bin2hex(random_bytes(5)));
        $editor->setFullName('Editor de teste');
        $editor->setEmail($editor->getUsername().'@example.test');
        $editor->setPassword('unused');
        $editor->setRoles([$role]);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($editor);
        $entityManager->flush();
        $client->loginUser($editor);
        $client->request('GET', '/pt_BR/admin/layout/mural');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a#admin-settings-menu[href="/pt_BR/admin/configuracoes"]');
        $crawler = $client->getCrawler();
        $settings = $client->click($crawler->filter('#admin-settings-menu')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a.hub-card-link[href="/pt_BR/admin/layout/mural"]');
        $client->click($settings->filter('a.hub-card-link[href="/pt_BR/admin/layout/hub"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a#admin-settings-menu.active[href="/pt_BR/admin/configuracoes"]');
        $client->request('GET', '/pt_BR/admin/layout/mural');
        if (User::ROLE_ADMIN !== $role) {
            if (User::ROLE_MANAGER === $role) {
                self::assertSelectorTextContains('button#admin-management-menu', 'Gestão');
                self::assertSelectorTextContains('button#admin-operations-menu', 'Operacional');
                self::assertSelectorNotExists('#admin-modules-menu, a[href="/pt_BR/admin/gestao"], a[href="/pt_BR/admin/education"], a[href="/pt_BR/admin/health"], a.nav-link[href="/pt_BR/admin/base-operacional"], a.nav-link[href="/pt_BR/admin/post/"], a.nav-link[href="/pt_BR/admin/ai/"]');
            } else {
                self::assertSelectorNotExists('#admin-management-menu, #admin-operations-menu, #admin-modules-menu, a.nav-link[href="/pt_BR/admin/base-operacional"], a.nav-link[href="/pt_BR/admin/post/"], a.nav-link[href="/pt_BR/admin/ai/"]');
            }
            foreach (['/pt_BR/admin/base-operacional', '/pt_BR/admin/supervisor-registrations/gestor'] as $url) {
                $client->request('GET', $url);
                $managerPortal = User::ROLE_MANAGER === $role && '/pt_BR/admin/supervisor-registrations/gestor' === $url;
                self::assertResponseStatusCodeSame($managerPortal ? 200 : 403);
            }
            $client->request('GET', '/pt_BR/admin/layout/mural');
        }

        foreach (['driver', 'supervisor'] as $profile) {
            $url = '/pt_BR/admin/'.$profile.'-login-branding';
            $client->request('GET', '/pt_BR/admin/configuracoes');
            self::assertResponseIsSuccessful();
            if (User::ROLE_ADMIN === $role) {
                self::assertSelectorExists('a.hub-card-link[href="'.$url.'"]');
            } else {
                self::assertSelectorNotExists('a.hub-card-link[href="'.$url.'"]');
            }
            $client->request('GET', $url);
            self::assertResponseStatusCodeSame(User::ROLE_ADMIN === $role ? 200 : 403);
            $client->request('GET', '/pt_BR/admin/layout/mural');
        }
    }

    #[DataProvider('unauthorizedRoles')]
    public function testUnauthorizedProfileCannotAccessInstitutionalContentEditor(string $role): void
    {
        $client = self::createClient();
        $user = self::getContainer()->get(UserRepository::class)->findOneByUsername('john_user');
        self::assertNotNull($user);
        $user->setRoles([$role]);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->flush();
        $revisionCount = $entityManager->getRepository(PublicContentRevision::class)->count([]);
        $client->loginUser($user);

        $editor = '/pt_BR/admin/layout/mural';
        $client->request('GET', '/pt_BR/blog/');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#admin-settings-menu, a[href="'.$editor.'"]');
        $client->request('GET', '/pt_BR/admin/dashboard');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', $editor);
        self::assertResponseStatusCodeSame(403);
        foreach (['preview', 'save', 'restore'] as $action) {
            $client->request('POST', $editor, ['action' => $action, 'confirm_restore' => '1']);
            self::assertResponseStatusCodeSame(403);
        }
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertSame($revisionCount, $entityManager->getRepository(PublicContentRevision::class)->count([]));
    }

    public function testVisitorIsRedirectedToLoginOnDirectEditorAccess(): void
    {
        $client = self::createClient();
        $editor = '/pt_BR/admin/layout/mural';
        $client->request('GET', '/pt_BR/blog/');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#admin-settings-menu, a[href="'.$editor.'"]');
        foreach (['GET', 'POST'] as $method) {
            $client->request($method, $editor);
            self::assertResponseRedirects('http://localhost/pt_BR/login');
        }
    }

    #[DataProvider('editorRoles')]
    public function testDefaultsPreviewPublishAndExplicitRestore(string $role): void
    {
        $client = self::createClient();
        $adminPage = '/pt_BR/admin/layout/mural';
        $publicPage = '/pt_BR/blog/';
        $users = self::getContainer()->get(UserRepository::class);
        $visitor = $users->findOneByUsername('john_user');
        self::assertNotNull($visitor);
        $editor = new User();
        $editor->setUsername('editor_'.bin2hex(random_bytes(5)));
        $editor->setFullName('Editor de teste');
        $editor->setEmail($editor->getUsername().'@example.test');
        $editor->setPassword('unused');
        $editor->setRoles([$role]);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($editor);
        $entityManager->flush();
        $revisionFilter = ['pageKey' => BlogPublicContent::PAGE, 'locale' => BlogPublicContent::LOCALE];
        $initialRevisionCount = $entityManager->getRepository(PublicContentRevision::class)->count($revisionFilter);
        $testStarted = time();

        $client->loginUser($visitor);
        $client->request('POST', $adminPage, ['action' => 'save']);
        self::assertResponseStatusCodeSame(403);

        $client->loginUser($editor);
        if (User::ROLE_ADMIN !== $role) {
            $client->request('GET', '/pt_BR/admin/dashboard');
            self::assertResponseRedirects($adminPage);
            $client->request('GET', '/pt_BR/admin/post/');
            self::assertResponseStatusCodeSame(403);
        }
        $client->request('POST', $adminPage, ['action' => 'restore']);
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', $publicPage);
        self::assertSelectorTextContains('h1', 'Comunicados e atualizações');

        $crawler = $client->request('GET', $adminPage);
        self::assertSelectorTextContains('#admin-settings-menu', 'Configurações');
        self::assertSelectorExists('a#admin-settings-menu.active[href="/pt_BR/admin/configuracoes"]');
        $token = $crawler->filter('input[name="_token"]')->first()->attr('value');
        $fields = array_map(static fn (array $field): string => $field[2], BlogPublicContent::FIELDS);
        $fields['title'] = 'Mural sintético';
        $fields['quickText'] = '<script>alert(1)</script>';

        $client->request('POST', $adminPage, $fields + ['_token' => $token, 'action' => 'preview']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[aria-label="Prévia do mural"] h1', 'Mural sintético');
        $client->request('GET', $publicPage);
        self::assertSelectorTextContains('h1', 'Comunicados e atualizações');

        foreach (['   ', str_repeat('x', 141), ['invalid']] as $invalid) {
            $client->request('POST', $adminPage, array_replace($fields, ['title' => $invalid, '_token' => $token, 'action' => 'save']));
            self::assertResponseStatusCodeSame(422);
        }

        $client->request('POST', $adminPage, $fields + ['_token' => $token, 'action' => 'save']);
        self::assertResponseRedirects($adminPage, 303);
        $client->request('GET', $publicPage);
        self::assertSelectorTextContains('h1', 'Mural sintético');
        self::assertSelectorTextContains('#sidebar', '<script>alert(1)</script>');
        self::assertSelectorNotExists('#sidebar script');

        $client->request('POST', $adminPage, ['_token' => $token, 'action' => 'restore']);
        self::assertResponseStatusCodeSame(422);
        $client->request('GET', $publicPage);
        self::assertSelectorTextContains('h1', 'Mural sintético');

        $client->request('POST', $adminPage, ['_token' => $token, 'action' => 'restore', 'confirm_restore' => '1']);
        self::assertResponseRedirects($adminPage, 303);
        $client->request('GET', $publicPage);
        self::assertSelectorTextContains('h1', 'Comunicados e atualizações');
        $client->request('GET', '/pt_BR/blog/rss.xml');
        self::assertResponseIsSuccessful();

        $revisions = self::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(PublicContentRevision::class);
        self::assertSame($initialRevisionCount + 2, $revisions->count($revisionFilter));
        $revisions = $revisions->findBy($revisionFilter, ['id' => 'DESC'], 2);
        self::assertSame($editor->getUserIdentifier(), $revisions[0]->getAuthor());
        self::assertSame($editor->getUserIdentifier(), $revisions[1]->getAuthor());
        self::assertNull($revisions[0]->getContent());
        self::assertSame($fields, $revisions[1]->getContent());
        self::assertGreaterThanOrEqual($testStarted, $revisions[1]->getCreatedAt()->getTimestamp());
        self::assertGreaterThanOrEqual($revisions[1]->getCreatedAt(), $revisions[0]->getCreatedAt());

        $client->request('GET', $adminPage);
        self::assertSelectorTextContains('section.content-card li:first-child', $editor->getUserIdentifier().' · Restauração');
        self::assertSelectorTextContains('section.content-card li:nth-child(2)', $editor->getUserIdentifier().' · Publicação');
    }
}
