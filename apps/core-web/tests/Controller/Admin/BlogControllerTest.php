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

use App\Entity\User;
use App\Repository\PostRepository;
use App\Repository\UserRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Functional test for the controllers defined inside the BlogController used
 * for managing the blog in the backend.
 *
 * See https://symfony.com/doc/current/testing.html#functional-tests
 *
 * Whenever you test resources protected by a firewall, consider using the
 * technique explained in:
 * https://symfony.com/doc/current/testing/http_authentication.html
 *
 * Execute the application tests using this command (requires PHPUnit to be installed):
 *
 *     $ cd your-symfony-project/
 *     $ ./vendor/bin/phpunit
 */
class BlogControllerTest extends WebTestCase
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

    #[DataProvider('getUrlsForRegularUsers')]
    public function testAccessDeniedForRegularUsers(string $httpMethod, string $url): void
    {
        $this->client->getCookieJar()->clear();

        /** @var UserRepository $userRepository */
        $userRepository = $this->client->getContainer()->get(UserRepository::class);
        /** @var User $user */
        $user = $userRepository->findOneByUsername('john_user');
        $this->client->loginUser($user);

        $this->client->request($httpMethod, $url);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public static function getUrlsForRegularUsers(): \Generator
    {
        yield ['GET', '/pt_BR/admin/post/'];
        yield ['GET', '/pt_BR/admin/post/1'];
        yield ['GET', '/pt_BR/admin/post/1/edit'];
        yield ['POST', '/pt_BR/admin/post/1/delete'];
    }

    public function testAdminBackendHomePage(): void
    {
        $this->client->request('GET', '/pt_BR/admin/post/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists(
            'body#admin_post_index #main tbody tr',
            'The backend homepage displays all the available posts.'
        );
    }

    /**
     * This test changes the database contents by creating a new blog post. However,
     * thanks to the DAMADoctrineTestBundle and its PHPUnit listener, all changes
     * to the database are rolled back when this test completes. This means that
     * all the application tests begin with the same database contents.
     */
    public function testAdminNewPost(): void
    {
        $postTitle = 'Blog Post Title '.mt_rand();
        $postSummary = $this->generateRandomString(255);
        $postContent = $this->generateRandomString(1024);

        $crawler = $this->client->request('GET', '/pt_BR/admin/post/new');
        $this->client->submit($crawler->filter('form[name="post"]')->form([
            'post[title]' => $postTitle,
            'post[summary]' => $postSummary,
            'post[content]' => $postContent,
        ]));

        $this->assertResponseRedirects('/pt_BR/admin/post/', Response::HTTP_SEE_OTHER);

        /** @var PostRepository $postRepository */
        $postRepository = static::getContainer()->get(PostRepository::class);

        $post = $postRepository->findOneByTitle($postTitle);

        $this->assertNotNull($post);
        $this->assertSame($postSummary, $post->getSummary());
        $this->assertSame($postContent, $post->getContent());
    }

    public function testAdminNewDuplicatedPost(): void
    {
        $postTitle = 'Blog Post Title '.mt_rand();
        $postSummary = $this->generateRandomString(255);
        $postContent = $this->generateRandomString(1024);

        $crawler = $this->client->request('GET', '/pt_BR/admin/post/new');
        $form = $crawler->filter('form[name="post"]')->form([
            'post[title]' => $postTitle,
            'post[summary]' => $postSummary,
            'post[content]' => $postContent,
        ]);
        $this->client->submit($form);
        $this->assertResponseRedirects('/pt_BR/admin/post/', Response::HTTP_SEE_OTHER);

        // post titles must be unique, so trying to create the same post twice should result in an error
        $this->client->submit($form);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSelectorExists('form[name="post"] #post_title.is-invalid');

        $posts = static::getContainer()->get(PostRepository::class);
        $this->assertSame(1, $posts->count(['title' => $postTitle]));
    }

    public function testAdminShowPost(): void
    {
        $this->client->request('GET', '/pt_BR/admin/post/1');

        $this->assertResponseIsSuccessful();
    }

    public function testAdministratorCannotManageAnotherAuthorsPost(): void
    {
        $users = static::getContainer()->get(UserRepository::class);
        $author = $users->findOneByUsername('jane_admin');
        $otherAdmin = $users->findOneByUsername('tom_admin');
        self::assertNotNull($author);
        self::assertNotNull($otherAdmin);
        $post = static::getContainer()->get(PostRepository::class)->findOneBy(['author' => $author]);
        self::assertNotNull($post);
        $url = '/pt_BR/admin/post/'.$post->getId();

        $this->client->loginUser($otherAdmin);
        foreach ([['GET', $url], ['GET', $url.'/edit'], ['POST', $url.'/delete']] as [$method, $path]) {
            $this->client->request($method, $path);
            self::assertResponseStatusCodeSame(403);
        }

        $this->client->loginUser($author);
        $this->client->request('GET', $url.'/edit');
        self::assertResponseIsSuccessful();
    }

    /**
     * This test changes the database contents by editing a blog post. However,
     * thanks to the DAMADoctrineTestBundle and its PHPUnit listener, all changes
     * to the database are rolled back when this test completes. This means that
     * all the application tests begin with the same database contents.
     */
    public function testAdminEditPost(): void
    {
        $newBlogPostTitle = 'Blog Post Title '.mt_rand();

        $crawler = $this->client->request('GET', '/pt_BR/admin/post/1/edit');
        $this->client->submit($crawler->filter('form[name="post"]')->form([
            'post[title]' => $newBlogPostTitle,
        ]));

        $this->assertResponseRedirects('/pt_BR/admin/post/1/edit', Response::HTTP_SEE_OTHER);

        /** @var PostRepository $postRepository */
        $postRepository = static::getContainer()->get(PostRepository::class);

        /** @var \App\Entity\Post $post */
        $post = $postRepository->find(1);

        $this->assertSame($newBlogPostTitle, $post->getTitle());
    }

    /**
     * This test changes the database contents by deleting a blog post. However,
     * thanks to the DAMADoctrineTestBundle and its PHPUnit listener, all changes
     * to the database are rolled back when this test completes. This means that
     * all the application tests begin with the same database contents.
     */
    public function testAdminDeletePost(): void
    {
        $crawler = $this->client->request('GET', '/pt_BR/admin/post/1');
        $this->client->submit($crawler->filter('#delete-form')->form());

        $this->assertResponseRedirects('/pt_BR/admin/post/', Response::HTTP_SEE_OTHER);

        /** @var PostRepository $postRepository */
        $postRepository = static::getContainer()->get(PostRepository::class);

        $this->assertNull($postRepository->find(1));
    }

    private function generateRandomString(int $length): string
    {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

        return mb_substr(str_shuffle(str_repeat($chars, (int) ceil($length / mb_strlen($chars)))), 1, $length);
    }
}
