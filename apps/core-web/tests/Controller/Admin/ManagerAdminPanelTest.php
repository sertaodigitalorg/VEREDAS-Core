<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Operations\Supervisor;
use App\Entity\Operations\SupervisorRegistrationRequest;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ManagerAdminPanelTest extends WebTestCase
{
    public function testEmptyManagerSubmissionShowsErrorsWithoutCreatingAnAccount(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser(User::ROLE_ADMIN));
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $users = $em->getRepository(User::class)->count([]);
        $supervisors = $em->getRepository(Supervisor::class)->count([]);

        $page = $client->request('GET', '/pt_BR/admin/base-operacional/gestores/new');
        $form = $page->selectButton('Salvar')->form(['education_entity[fullName]' => '   ']);
        $client->submit($form);

        self::assertResponseStatusCodeSame(422);
        foreach (['fullName', 'cpf', 'phone', 'username', 'email'] as $field) {
            self::assertSelectorExists('#education_entity_'.$field.'.is-invalid');
        }
        self::assertSelectorNotExists('#education_entity_qualification.is-invalid');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertSame($users, $em->getRepository(User::class)->count([]));
        self::assertSame($supervisors, $em->getRepository(Supervisor::class)->count([]));
    }

    public function testAdminCanCreateFilterEditAndSeparateManagersFromSupervisors(): void
    {
        $client = self::createClient();
        $admin = $this->createUser(User::ROLE_ADMIN);
        $client->loginUser($admin);

        // Open Gestores panel
        $crawler = $client->request('GET', '/pt_BR/admin/base-operacional/gestores/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Salvar')->form([
            'education_entity[fullName]' => 'Gestor Teste Painel',
            'education_entity[cpf]' => '52998224725',
            'education_entity[phone]' => '83999990001',
            'education_entity[username]' => 'gestor_painel_1',
            'education_entity[email]' => 'gestor_painel_1@example.test',
            'education_entity[plainPassword]' => 'SenhaForte123!',
            'education_entity[qualification]' => 'Diretoria de Transporte',
            'education_entity[status]' => 'Ativo',
        ]);
        $client->submit($form);
        self::assertResponseRedirects('/pt_BR/admin/base-operacional/gestores', 303);

        // Verify appears in Gestores list and NOT in Supervisores (monitores) list
        $gestoresPage = $client->request('GET', '/pt_BR/admin/base-operacional/gestores');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Gestor Teste Painel', $gestoresPage->text());

        $supervisoresPage = $client->request('GET', '/pt_BR/admin/base-operacional/monitores');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Gestor Teste Painel', $supervisoresPage->text());

        // Verify linked user has ROLE_MANAGER and admin can edit fullName & status
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $record = $em->getRepository(Supervisor::class)->findOneBy(['cpf' => '52998224725']);
        self::assertInstanceOf(Supervisor::class, $record);
        self::assertContains(User::ROLE_MANAGER, $record->getUser()?->getRoles() ?? []);

        $editCrawler = $client->request('GET', '/pt_BR/admin/base-operacional/gestores/'.$record->getId().'/edit');
        self::assertResponseIsSuccessful();
        $invalidForm = $editCrawler->selectButton('Salvar')->form([
            'education_entity[fullName]' => '',
            'education_entity[status]' => '',
        ]);
        $editCrawler = $client->submit($invalidForm);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#education_entity_fullName.is-invalid');
        self::assertSelectorExists('#education_entity_status.is-invalid');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $unchanged = $em->getRepository(Supervisor::class)->find($record->getId());
        self::assertSame('Gestor Teste Painel', $unchanged?->getFullName());
        self::assertTrue($unchanged?->getUser()?->isActive());

        $editForm = $editCrawler->selectButton('Salvar')->form([
            'education_entity[fullName]' => 'Gestor Editado Admin',
            'education_entity[status]' => 'Inativo',
        ]);
        $client->submit($editForm);
        self::assertResponseRedirects('/pt_BR/admin/base-operacional/gestores', 303);

        $em->clear();
        $updated = $em->getRepository(Supervisor::class)->find($record->getId());
        self::assertSame('Gestor Editado Admin', $updated?->getFullName());
        self::assertSame('Gestor Editado Admin', $updated?->getUser()?->getFullName());
        self::assertFalse($updated?->getUser()?->isActive());
    }

    public function testAdminCanEditDeleteAndClearManagerRegistrationRequests(): void
    {
        $client = self::createClient();
        $admin = $this->createUser(User::ROLE_ADMIN);
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $req1 = $this->createRegistration($em, true, 'gestor_req_1', '11144477735', 'Gestor Solicitante 1');
        $req2 = $this->createRegistration($em, true, 'gestor_req_2', '12345678909', 'Gestor Solicitante 2');
        $supReq = $this->createRegistration($em, false, 'sup_req_1', '98765432100', 'Supervisor Intocado');

        $client->loginUser($admin);

        // Edit req1
        $editPage = $client->request('GET', '/pt_BR/admin/supervisor-registrations/gestor/'.$req1->getId().'/edit');
        self::assertResponseIsSuccessful();
        $editToken = $editPage->filter('input[name="token"]')->first()->attr('value');

        $client->request('POST', '/pt_BR/admin/supervisor-registrations/gestor/'.$req1->getId().'/edit', [
            'token' => $editToken,
            'fullName' => 'Gestor Solicitante Editado',
            'jobTitle' => 'Coordenacao Geral',
            'cpf' => '11144477735',
            'phone' => '83988887777',
            'username' => 'gestor_req_1',
            'email' => 'gestor_req_1@example.test',
            'status' => SupervisorRegistrationRequest::STATUS_PENDING,
        ]);
        self::assertResponseRedirects('/pt_BR/admin/supervisor-registrations/gestor?status=all', 303);

        // Delete req1 individually
        $listPage = $client->request('GET', '/pt_BR/admin/supervisor-registrations/gestor?status=all');
        self::assertStringContainsString('Gestor Solicitante Editado', $listPage->text());
        $delForm = $listPage->filter('form[action$="/gestor/'.$req1->getId().'/delete"]')->first();
        $client->request('POST', $delForm->attr('action'), [
            'token' => $delForm->filter('input[name="token"]')->first()->attr('value'),
            'statusFilter' => 'all',
        ]);
        self::assertResponseRedirects('/pt_BR/admin/supervisor-registrations/gestor?status=all', 303);

        // Clear all remaining manager requests (must remove req2 but keep supReq!)
        $afterDel = $client->request('GET', '/pt_BR/admin/supervisor-registrations/gestor?status=all');
        self::assertStringNotContainsString('Gestor Solicitante Editado', $afterDel->text());
        self::assertStringContainsString('Gestor Solicitante 2', $afterDel->text());

        $clearForm = $afterDel->filter('form[action$="/gestor/clear"]')->first();
        $client->request('POST', $clearForm->attr('action'), [
            'token' => $clearForm->filter('input[name="token"]')->first()->attr('value'),
        ]);
        self::assertResponseRedirects('/pt_BR/admin/supervisor-registrations/gestor', 303);

        $em->clear();
        self::assertSame(0, $em->getRepository(SupervisorRegistrationRequest::class)->count(['managerRequest' => true]));
        self::assertNotNull($em->find(SupervisorRegistrationRequest::class, $supReq->getId()));
    }

    public function testManagerHasFullOperationalAutonomyWithoutTechnicalAdminAccess(): void
    {
        $client = self::createClient();
        $manager = $this->createUser(User::ROLE_MANAGER);
        $client->loginUser($manager);

        // Manager sees Gestor hub and all 4 operational panels + registration queues
        foreach ([
            '/pt_BR/admin/gestor',
            '/pt_BR/admin/base-operacional/motoristas',
            '/pt_BR/admin/base-operacional/monitores',
            '/pt_BR/admin/base-operacional/veiculos',
            '/pt_BR/admin/base-operacional/gestores',
            '/pt_BR/admin/supervisor-registrations/gestor',
            '/pt_BR/admin/supervisor-registrations',
        ] as $allowedUrl) {
            $client->request('GET', $allowedUrl);
            self::assertResponseIsSuccessful($allowedUrl);
        }

        // Manager can register another manager (e.g. Secretário de Saúde)
        $crawler = $client->request('GET', '/pt_BR/admin/base-operacional/gestores/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Salvar')->form([
            'education_entity[fullName]' => 'Secretario Saude Teste',
            'education_entity[cpf]' => '39053344705',
            'education_entity[phone]' => '83999991111',
            'education_entity[username]' => 'sec_saude_1',
            'education_entity[email]' => 'sec_saude_1@example.test',
            'education_entity[plainPassword]' => 'SenhaForte123!',
            'education_entity[qualification]' => 'Secretario de Saude',
            'education_entity[status]' => 'Ativo',
        ]);
        $client->submit($form);
        self::assertResponseRedirects('/pt_BR/admin/base-operacional/gestores', 303);

        // Manager CANNOT access technical admin panels (no privilege escalation)
        foreach ([
            '/pt_BR/admin/base-operacional',
            '/pt_BR/admin/base-operacional/usuarios-internos',
            '/pt_BR/admin/education',
            '/pt_BR/admin/health',
        ] as $forbiddenUrl) {
            $client->request('GET', $forbiddenUrl);
            self::assertResponseStatusCodeSame(403, $forbiddenUrl);
        }
    }

    #[DataProvider('nonAdminRoles')]
    public function testNonAdminRolesCannotAccessManagerPanelOrRequests(string $role): void
    {
        $client = self::createClient();
        $user = $this->createUser($role);
        $client->loginUser($user);

        $client->request('GET', '/pt_BR/admin/gestor');
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/pt_BR/admin/base-operacional/gestores');
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/pt_BR/admin/supervisor-registrations/gestor');
        self::assertResponseStatusCodeSame(403);
    }

    public static function nonAdminRoles(): iterable
    {
        yield 'supervisor' => [User::ROLE_SUPERVISOR];
        yield 'usuario comum' => [User::ROLE_USER];
    }

    private function createUser(string $role): User
    {
        $user = new User();
        $user->setUsername('mgr_t_'.bin2hex(random_bytes(4)));
        $user->setFullName('Usuario Teste');
        $user->setEmail($user->getUsername().'@example.test');
        $user->setPassword('unused');
        $user->setRoles([$role]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function createRegistration(
        EntityManagerInterface $em,
        bool $isManager,
        string $username,
        string $cpf,
        string $fullName,
    ): SupervisorRegistrationRequest {
        $req = new SupervisorRegistrationRequest();
        $req->setManagerRequest($isManager);
        if ($isManager) {
            $req->setJobTitle('Gestor Escolar');
        }
        $req->setFullName($fullName);
        $req->setCpf($cpf);
        $req->setPhone('83999990000');
        $req->setUsername($username);
        $req->setEmail($username.'@example.test');
        $req->setPasswordHash('hashed-unused');
        $em->persist($req);
        $em->flush();

        return $req;
    }
}
