<?php

namespace App\Tests\Controller;

use App\Entity\PublicContentRevision;
use App\Repository\UserRepository;
use App\Service\BlogPublicContent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class BlogPublicContentTest extends WebTestCase
{
    public function testDefaultsPreviewPublishAndExplicitRestore(): void
    {
        $client = self::createClient();
        $adminPage = '/pt_BR/admin/layout/mural';
        $publicPage = '/pt_BR/blog/';
        $users = self::getContainer()->get(UserRepository::class);
        $admin = $users->findOneByUsername('jane_admin');
        $visitor = $users->findOneByUsername('john_user');
        self::assertNotNull($admin);
        self::assertNotNull($visitor);

        $client->loginUser($visitor);
        $client->request('POST', $adminPage, ['action' => 'save']);
        self::assertResponseStatusCodeSame(403);

        $client->loginUser($admin);
        $client->request('POST', $adminPage, ['action' => 'restore']);
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', $publicPage);
        self::assertSelectorTextContains('h1', 'Comunicados e atualizações');

        $crawler = $client->request('GET', $adminPage);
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
            ->getRepository(PublicContentRevision::class)->findBy(['pageKey' => 'blog', 'locale' => 'pt_BR'], ['id' => 'DESC'], 2);
        self::assertSame($admin->getUserIdentifier(), $revisions[0]->getAuthor());
        self::assertNull($revisions[0]->getContent());
        self::assertSame($fields, $revisions[1]->getContent());
    }
}
