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

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Functional test for the controllers defined inside the UserController used
 * for managing the current logged user.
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
final class UserControllerTest extends WebTestCase
{
    public function testLoginWithDotAndHyphenInUsername(): void
    {
        $client = static::createClient();
        $repository = static::getContainer()->get(UserRepository::class);
        $user = $repository->findOneByUsername('jane_admin');
        $this->assertInstanceOf(User::class, $user);

        $username = 'admin.teste-municipal';
        $user->setUsername($username);
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $crawler = $client->request('GET', '/pt_BR/login');
        $form = $crawler->filter('form[action="/pt_BR/login"]')->form([
            '_username' => $username,
            '_password' => 'kitten',
        ]);
        $client->submit($form, serverParameters: ['HTTP_ORIGIN' => 'http://localhost']);

        $this->assertResponseRedirects('/pt_BR/admin/dashboard');
        $dashboard = $client->followRedirect();
        $this->assertResponseIsSuccessful();

        $client->click($dashboard->filter('a[href*="/logout"]')->link());
        $this->assertResponseRedirects();
        $client->request('GET', '/pt_BR/admin/dashboard');
        $this->assertResponseRedirects('http://localhost/pt_BR/login');
    }

    #[DataProvider('getUrlsForAnonymousUsers')]
    public function testAccessDeniedForAnonymousUsers(string $httpMethod, string $url): void
    {
        $client = static::createClient();
        $client->request($httpMethod, $url);

        $this->assertResponseRedirects(
            'http://localhost/pt_BR/login',
            Response::HTTP_FOUND,
            \sprintf('The %s secure URL redirects to the login form.', $url)
        );
    }

    public static function getUrlsForAnonymousUsers(): \Generator
    {
        yield ['GET', '/pt_BR/profile/edit'];
        yield ['GET', '/pt_BR/profile/change-password'];
    }

    public function testEditUser(): void
    {
        $client = static::createClient();

        /** @var UserRepository $userRepository */
        $userRepository = $client->getContainer()->get(UserRepository::class);

        /** @var User $user */
        $user = $userRepository->findOneByUsername('jane_admin');

        $newUserEmail = 'admin_jane@example.test';

        $client->loginUser($user);

        $crawler = $client->request('GET', '/pt_BR/profile/edit');
        $client->submit($crawler->filter('form[name="user"]')->form([
            'user[email]' => $newUserEmail,
        ]));

        $this->assertResponseRedirects('/pt_BR/profile/edit', Response::HTTP_SEE_OTHER);

        $user = $userRepository->findOneByEmail($newUserEmail);

        $this->assertNotNull($user);
        $this->assertSame($newUserEmail, $user->getEmail());
    }

    public function testChangePassword(): void
    {
        $client = static::createClient();

        /** @var UserRepository $userRepository */
        $userRepository = $client->getContainer()->get(UserRepository::class);

        /** @var User $user */
        $user = $userRepository->findOneByUsername('jane_admin');

        $newUserPassword = 'new-password';

        $client->loginUser($user);
        $crawler = $client->request('GET', '/pt_BR/profile/change-password');
        $client->submit($crawler->filter('form[name="change_password"]')->form([
            'change_password[currentPassword]' => 'kitten',
            'change_password[newPassword][first]' => $newUserPassword,
            'change_password[newPassword][second]' => $newUserPassword,
        ]));

        $this->assertResponseRedirects();
        $this->assertResponseRedirects(
            '/',
            Response::HTTP_FOUND,
            'Changing password logout the user.'
        );
    }
}
