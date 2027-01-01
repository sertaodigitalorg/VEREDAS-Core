<?php

declare(strict_types=1);

namespace App\Tests\Api\Controller;

use App\Api\Controller\SupervisorAuthController;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ManagerProvisioningPolicyTest extends WebTestCase
{
    private const SUPERVISOR_ORIGIN = 'http://localhost:4403';
    private const MANAGER_ORIGIN = 'http://localhost:4405';

    public function testDisabledByDefaultBlocksPublicManagerRegistrationWith403(): void
    {
        self::bootKernel();
        $controller = new SupervisorAuthController(self::SUPERVISOR_ORIGIN, self::MANAGER_ORIGIN, false);
        $controller->setContainer(static::getContainer());

        $policyRequest = Request::create('/api/v1/supervisor/registration-policy', 'GET', server: [
            'HTTP_ORIGIN' => self::MANAGER_ORIGIN,
        ]);
        $policyResponse = $controller->registrationPolicy($policyRequest);
        $this->assertSame(200, $policyResponse->getStatusCode());
        $policyData = json_decode((string) $policyResponse->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $this->assertFalse($policyData['publicManagerRegistrationEnabled']);
        $this->assertTrue($policyData['publicSupervisorRegistrationEnabled']);

        $registerRequest = Request::create(
            '/api/v1/supervisor/registrations',
            'POST',
            server: ['HTTP_ORIGIN' => self::MANAGER_ORIGIN, 'CONTENT_TYPE' => 'application/json'],
            content: json_encode([
                'fullName' => 'Gestor Publico Bloqueado',
                'jobTitle' => 'Secretario',
                'cpf' => '12345678901',
                'phone' => '(83) 99999-0000',
                'email' => 'bloqueado@municipio.example.org',
                'username' => 'gestor.bloqueado',
                'password' => 'SenhaSegura123',
            ], \JSON_THROW_ON_ERROR),
        );

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $registerResponse = $controller->register($registerRequest, $em, $hasher);
        $this->assertSame(403, $registerResponse->getStatusCode());
        $this->assertStringContainsString('desabilitada pela politica institucional', (string) $registerResponse->getContent());
    }

    public function testPolicyEndpointReturnsEnabledStateInTestEnvironment(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/supervisor/registration-policy', server: [
            'HTTP_ORIGIN' => self::MANAGER_ORIGIN,
        ]);

        $this->assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $this->assertTrue($data['publicManagerRegistrationEnabled']);
        $this->assertTrue($data['publicSupervisorRegistrationEnabled']);
    }

    public function testPolicyEndpointRejectsUnauthorizedOriginWith403(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/supervisor/registration-policy', server: [
            'HTTP_ORIGIN' => 'https://evil.example.org',
        ]);

        $this->assertResponseStatusCodeSame(403);
    }
}
