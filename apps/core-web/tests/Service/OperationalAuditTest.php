<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Operations\OperationalAuditEvent;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\OperationalAuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class OperationalAuditTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private OperationalAuditLogger $logger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->logger = new OperationalAuditLogger($this->em);
        $this->em->getConnection()->executeStatement('DELETE FROM operations_audit_event');
    }

    public function testAuditLoggerRedactsSensitiveMetadataAndFiltersByCategoryAndOutcome(): void
    {
        $this->logger->record(
            category: OperationalAuditEvent::CATEGORY_SECURITY,
            action: 'auth.denied',
            actor: 'supervisor.teste',
            outcome: OperationalAuditEvent::OUTCOME_DENIED,
            scope: 'Saude',
            resourceType: 'vehicle',
            resourceId: '14',
            metadata: [
                'plate' => 'QWE1A23',
                'password' => 'segredo-nao-logar',
                'accessToken' => 'abc123token',
                'nested' => [
                    'cpf' => '11122233344',
                    'cnh' => '9988776655',
                    'authorization' => 'Bearer xyz',
                    'reason' => 'missing_grant',
                ],
            ],
        );

        $this->logger->record(
            category: OperationalAuditEvent::CATEGORY_DEVICE,
            action: 'sync.offline_replay',
            actor: 'edge-bus-01',
            outcome: OperationalAuditEvent::OUTCOME_SUCCESS,
            scope: 'Edge',
            metadata: ['eventsSynced' => 3],
        );

        $securityDenied = $this->logger->recent(OperationalAuditEvent::CATEGORY_SECURITY, OperationalAuditEvent::OUTCOME_DENIED);
        $this->assertCount(1, $securityDenied);

        $meta = $securityDenied[0]->getMetadata();
        $this->assertIsArray($meta);
        $this->assertSame('QWE1A23', $meta['plate']);
        $this->assertSame('[REDACTED]', $meta['password']);
        $this->assertSame('[REDACTED]', $meta['accessToken']);
        $this->assertSame('[REDACTED]', $meta['nested']['cpf']);
        $this->assertSame('[REDACTED]', $meta['nested']['cnh']);
        $this->assertSame('[REDACTED]', $meta['nested']['authorization']);
        $this->assertSame('missing_grant', $meta['nested']['reason']);

        $deviceEvents = $this->logger->recent(OperationalAuditEvent::CATEGORY_DEVICE);
        $this->assertCount(1, $deviceEvents);
        $this->assertSame('sync.offline_replay', $deviceEvents[0]->getAction());
    }

    public function testAdminCanReadAuditApiWhileNonAdminReceives403(): void
    {
        $this->logger->record(
            category: OperationalAuditEvent::CATEGORY_CHANGE,
            action: 'vehicle.updated',
            actor: 'jane_admin',
            outcome: OperationalAuditEvent::OUTCOME_SUCCESS,
            scope: 'Frota',
            resourceType: 'vehicle',
            resourceId: '99',
            metadata: ['secret' => 'nao-expor', 'status' => 'Ativo'],
        );

        /** @var UserRepository $users */
        $users = static::getContainer()->get(UserRepository::class);
        $admin = $users->findOneByUsername('jane_admin');
        $this->assertInstanceOf(User::class, $admin);
        $this->client->loginUser($admin);

        $this->client->request('GET', '/api/v1/admin/audit-events?category=change');
        $this->assertResponseIsSuccessful();
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $this->assertCount(1, $payload['events']);
        $this->assertSame('[REDACTED]', $payload['events'][0]['metadata']['secret']);
        $this->assertSame('Ativo', $payload['events'][0]['metadata']['status']);

        $regularUser = $users->findOneByUsername('john_user');
        $this->assertInstanceOf(User::class, $regularUser);
        $this->client->loginUser($regularUser);

        $this->client->request('GET', '/api/v1/admin/audit-events');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
