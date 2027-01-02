<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Operations\Supervisor;
use App\Entity\Operations\SupervisorSession;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AccountLifecycleSecurityTest extends WebTestCase
{
    public function testInactiveAccountCannotLoginAndActiveSessionIsRevokedImmediately(): void
    {
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $user = new User();
        $user->setFullName('Conta Teste Ciclo');
        $user->setUsername('ciclo_web_'.bin2hex(random_bytes(3)));
        $user->setEmail($user->getUsername().'@example.test');
        $user->setRoles([User::ROLE_USER]);
        $user->setPassword($hasher->hashPassword($user, 'SenhaForte123!'));
        $user->setIsActive(true);
        $em->persist($user);
        $em->flush();

        // Active user can log in via web form
        $loginPage = $client->request('GET', '/pt_BR/login');
        self::assertResponseIsSuccessful();
        $form = $loginPage->selectButton('Entrar')->form([
            '_username' => $user->getUsername(),
            '_password' => 'SenhaForte123!',
        ]);
        $client->submit($form);
        self::assertResponseRedirects();
        $client->followRedirect();

        // Confirm authenticated session works
        $client->request('GET', '/pt_BR/profile/edit');
        self::assertResponseIsSuccessful();

        // Inactivate user in DB while session is still active
        $managedUser = $em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $managedUser);
        $managedUser->setIsActive(false);
        $em->flush();
        $em->clear();

        // Next request with the same web session must be immediately revoked and redirected to login
        $client->request('GET', '/pt_BR/profile/edit');
        self::assertResponseRedirects('/pt_BR/login', 303);

        // Fresh login attempt by inactive user must be rejected by ActiveUserChecker
        $loginRetry = $client->request('GET', '/pt_BR/login');
        $retryForm = $loginRetry->selectButton('Entrar')->form([
            '_username' => $user->getUsername(),
            '_password' => 'SenhaForte123!',
        ]);
        $client->submit($retryForm);
        self::assertResponseRedirects();
        $afterRetry = $client->followRedirect();
        self::assertStringContainsString('Esta conta esta inativa', $afterRetry->text());
    }

    public function testEmptySubmissionsReturn422AcrossAllThreeAccountSlugs(): void
    {
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'jane_admin']);
        self::assertInstanceOf(User::class, $admin);
        $client->loginUser($admin);

        foreach (['gestores', 'monitores', 'usuarios-internos'] as $slug) {
            $crawler = $client->request('GET', '/pt_BR/admin/base-operacional/'.$slug.'/new');
            self::assertResponseIsSuccessful();
            $token = (string) $crawler->filter('input[name="education_entity[_token]"]')->attr('value');

            $client->request('POST', '/pt_BR/admin/base-operacional/'.$slug.'/new', [
                'education_entity' => [
                    '_token' => $token,
                ],
            ]);
            self::assertResponseStatusCodeSame(422, sprintf('Slug %s should reject empty payload with 422', $slug));
        }
    }

    public function testDirectUserEditAndInactivationSyncLinkedSupervisorAndRevokePwaSessions(): void
    {
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'jane_admin']);
        self::assertInstanceOf(User::class, $admin);
        $client->loginUser($admin);

        // Create a supervisor via monitores
        $newPage = $client->request('GET', '/pt_BR/admin/base-operacional/monitores/new');
        self::assertResponseIsSuccessful();
        $token = (string) $newPage->filter('input[name="education_entity[_token]"]')->attr('value');
        $suffix = bin2hex(random_bytes(3));
        $username = 'sup_sync_'.$suffix;

        $client->request('POST', '/pt_BR/admin/base-operacional/monitores/new', [
            'education_entity' => [
                '_token' => $token,
                'fullName' => 'Supervisor Sincronizado',
                'cpf' => '98765432100',
                'phone' => '83999990000',
                'username' => '  '.strtoupper($username).'  ',
                'email' => '  '.strtoupper($username).'@EXAMPLE.TEST  ',
                'plainPassword' => 'SenhaForte123!',
                'status' => 'Ativo',
            ],
        ]);
        self::assertResponseRedirects('/pt_BR/admin/base-operacional/monitores', 303);

        $em->clear();
        $user = $em->getRepository(User::class)->findOneBy(['username' => $username]);
        self::assertInstanceOf(User::class, $user);
        self::assertSame($username.'@example.test', $user->getEmail());

        $supervisor = $em->getRepository(Supervisor::class)->findOneBy(['user' => $user]);
        self::assertInstanceOf(Supervisor::class, $supervisor);
        self::assertTrue($supervisor->isActive());

        // Create an active PWA SupervisorSession for this user
        $pwaSession = new SupervisorSession();
        $pwaSession->setSupervisor($user);
        $pwaSession->setTokenHash(hash('sha256', 'tok-'.$suffix));
        $pwaSession->setExpiresAt(new \DateTimeImmutable('+1 day'));
        $em->persist($pwaSession);
        $em->flush();

        // Edit fullName directly via usuarios-internos and verify reverse sync to Supervisor
        $editPage = $client->request('GET', '/pt_BR/admin/base-operacional/usuarios-internos/'.$user->getId().'/edit');
        self::assertResponseIsSuccessful();
        $editToken = (string) $editPage->filter('input[name="education_entity[_token]"]')->attr('value');

        $client->request('POST', '/pt_BR/admin/base-operacional/usuarios-internos/'.$user->getId().'/edit', [
            'education_entity' => [
                '_token' => $editToken,
                'fullName' => 'Supervisor Nome Atualizado',
                'username' => $username,
                'email' => $username.'@example.test',
                'roles' => [User::ROLE_SUPERVISOR],
                'plainPassword' => '',
                'isActive' => '1',
            ],
        ]);
        self::assertResponseRedirects('/pt_BR/admin/base-operacional/usuarios-internos', 303);

        $em->clear();
        $reloadedSupervisor = $em->find(Supervisor::class, $supervisor->getId());
        self::assertInstanceOf(Supervisor::class, $reloadedSupervisor);
        self::assertSame('Supervisor Nome Atualizado', $reloadedSupervisor->getFullName());

        // Inactivate directly via usuarios-internos and verify Supervisor + PWA session revocation
        $editAgain = $client->request('GET', '/pt_BR/admin/base-operacional/usuarios-internos/'.$user->getId().'/edit');
        $inactivateToken = (string) $editAgain->filter('form[action$="/inactivate"] input[name="token"]')->attr('value');
        $client->request('POST', '/pt_BR/admin/base-operacional/usuarios-internos/'.$user->getId().'/inactivate', [
            'token' => $inactivateToken,
        ]);
        self::assertResponseRedirects('/pt_BR/admin/base-operacional/usuarios-internos', 303);

        $em->clear();
        $inactivatedUser = $em->find(User::class, $user->getId());
        $inactivatedSupervisor = $em->find(Supervisor::class, $supervisor->getId());
        self::assertInstanceOf(User::class, $inactivatedUser);
        self::assertInstanceOf(Supervisor::class, $inactivatedSupervisor);
        self::assertFalse($inactivatedUser->isActive());
        self::assertFalse($inactivatedSupervisor->isActive());
        self::assertSame('Inativo', $inactivatedSupervisor->getStatus());
        self::assertCount(0, $em->getRepository(SupervisorSession::class)->findBy(['supervisor' => $inactivatedUser]));

        // Show view never exposes password hash
        $showPage = $client->request('GET', '/pt_BR/admin/base-operacional/usuarios-internos/'.$user->getId());
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString((string) $inactivatedUser->getPassword(), (string) $client->getResponse()->getContent());
    }

    public function testLastActiveAdminCannotBeInactivatedOrDemotedAndDuplicatesReturn422(): void
    {
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'jane_admin']);
        self::assertInstanceOf(User::class, $admin);

        // Ensure jane_admin is the sole active admin in this test transaction
        foreach ($em->getRepository(User::class)->findAll() as $other) {
            if ($other->getId() !== $admin->getId() && \in_array(User::ROLE_ADMIN, $other->getRoles(), true)) {
                $other->setIsActive(false);
            }
        }
        $em->flush();

        $client->loginUser($admin);

        // Attempt to inactivate the last active admin via /inactivate
        $editPage = $client->request('GET', '/pt_BR/admin/base-operacional/usuarios-internos/'.$admin->getId().'/edit');
        self::assertResponseIsSuccessful();
        $inactivateToken = (string) $editPage->filter('form[action$="/inactivate"] input[name="token"]')->attr('value');

        $client->request('POST', '/pt_BR/admin/base-operacional/usuarios-internos/'.$admin->getId().'/inactivate', [
            'token' => $inactivateToken,
        ]);
        self::assertResponseRedirects('/pt_BR/admin/base-operacional/usuarios-internos', 303);

        $em->clear();
        $stillActiveAdmin = $em->find(User::class, $admin->getId());
        self::assertInstanceOf(User::class, $stillActiveAdmin);
        self::assertTrue($stillActiveAdmin->isActive());

        // Attempt to remove ROLE_ADMIN from the last active admin via /edit
        $editPage2 = $client->request('GET', '/pt_BR/admin/base-operacional/usuarios-internos/'.$admin->getId().'/edit');
        $editToken = (string) $editPage2->filter('input[name="education_entity[_token]"]')->attr('value');

        $client->request('POST', '/pt_BR/admin/base-operacional/usuarios-internos/'.$admin->getId().'/edit', [
            'education_entity' => [
                '_token' => $editToken,
                'fullName' => (string) $stillActiveAdmin->getFullName(),
                'username' => $stillActiveAdmin->getUsername(),
                'email' => (string) $stillActiveAdmin->getEmail(),
                'roles' => [User::ROLE_USER],
                'plainPassword' => '',
                'isActive' => '1',
            ],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('ultima conta administradora ativa', (string) $client->getResponse()->getContent());

        // Duplicate username/email (case-insensitive) rejected with 422
        $newPage = $client->request('GET', '/pt_BR/admin/base-operacional/usuarios-internos/new');
        $newToken = (string) $newPage->filter('input[name="education_entity[_token]"]')->attr('value');
        $client->request('POST', '/pt_BR/admin/base-operacional/usuarios-internos/new', [
            'education_entity' => [
                '_token' => $newToken,
                'fullName' => 'Conta Duplicada',
                'username' => '  JANE_ADMIN  ',
                'email' => '  '.strtoupper((string) $stillActiveAdmin->getEmail()).'  ',
                'roles' => [User::ROLE_USER],
                'plainPassword' => 'SenhaForte123!',
                'isActive' => '1',
            ],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Ja existe uma conta', (string) $client->getResponse()->getContent());
    }
}
