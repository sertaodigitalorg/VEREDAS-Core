<?php

namespace App\Tests\Api\Controller;

use App\Api\Controller\SyncController;
use App\Api\Security\ApiCorsPolicy;
use App\Api\Security\EdgeDeviceAuthenticator;
use App\Api\Sync\SyncEnvelopeValidator;
use App\Entity\SyncEvent;
use App\Entity\User;
use App\Repository\SyncEventRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\PDO\Exception as PdoException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class SyncControllerTest extends WebTestCase
{
    protected function tearDown(): void
    {
        unset($_ENV['EDGE_SYNC_TOKENS'], $_SERVER['EDGE_SYNC_TOKENS'], $_ENV['EDGE_SYNC_TOKEN'], $_SERVER['EDGE_SYNC_TOKEN'], $_ENV['API_ALLOWED_ORIGINS'], $_SERVER['API_ALLOWED_ORIGINS']);
        parent::tearDown();
    }

    public function testSyncRejectsUnauthenticatedAndMismatchedDeviceCredentials(): void
    {
        $_ENV['EDGE_SYNC_TOKENS'] = $_SERVER['EDGE_SYNC_TOKENS'] = '{"veiculo-sintetico-01":"tok-dev-01","veiculo-sintetico-02":"tok-dev-02"}';
        $_ENV['API_ALLOWED_ORIGINS'] = $_SERVER['API_ALLOWED_ORIGINS'] = 'https://edge.example.org';

        $client = self::createClient();
        $envelope = $this->validEnvelope('evt-auth-1', 'veiculo-sintetico-01');

        // 1. Missing Authorization header -> 401
        $client->request('POST', '/api/v1/sync', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => 'https://evil.example.net',
        ], json_encode($envelope, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(401);
        self::assertNull($client->getResponse()->headers->get('Access-Control-Allow-Origin'));
        self::assertStringContainsString('Origin', (string) $client->getResponse()->headers->get('Vary'));

        // 2. Wrong token -> 401
        $client->request('POST', '/api/v1/sync', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer tok-invalido',
        ], json_encode($envelope, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(401);

        // 3. Valid token for device 02 trying to spoof edgeId 01 -> 403
        $client->request('POST', '/api/v1/sync', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer tok-dev-02',
            'HTTP_ORIGIN' => 'https://edge.example.org',
        ], json_encode($envelope, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(403);
        self::assertSame('https://edge.example.org', $client->getResponse()->headers->get('Access-Control-Allow-Origin'));
    }

    public function testSyncEnforcesContentBasedIdempotencyAndDetectsCollisions(): void
    {
        $_ENV['EDGE_SYNC_TOKENS'] = $_SERVER['EDGE_SYNC_TOKENS'] = 'veiculo-sintetico-01:tok-sync-01';

        $client = self::createClient();
        $eventId = 'evt-idem-'.bin2hex(random_bytes(4));
        $envelope = $this->validEnvelope($eventId, 'veiculo-sintetico-01');

        // First ingest -> 202 accepted
        $client->request('POST', '/api/v1/sync', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer tok-sync-01',
        ], json_encode($envelope, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(202);
        $first = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('accepted', $first['status']);
        self::assertSame('1.0', $first['contractVersion']);
        self::assertNotEmpty($first['contentHash']);

        // Identical content with reordered keys and equivalent UTC offset -> 200 duplicate
        $reordered = [
            'contractVersion' => '1.0',
            'payload' => ['rotaId' => 4, 'passageiroId' => 101],
            'occurredAt' => '2026-12-18T15:00:00-03:00',
            'edgeId' => 'veiculo-sintetico-01',
            'event' => 'passageiro_confirmado',
            'eventId' => $eventId,
        ];
        $client->request('POST', '/api/v1/sync', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer tok-sync-01',
        ], json_encode($reordered, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(200);
        $second = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('duplicate', $second['status']);
        self::assertSame($first['contentHash'], $second['contentHash']);

        // Collision: same eventId, DIFFERENT payload -> 409 Conflict
        $tampered = $envelope;
        $tampered['payload'] = ['passageiroId' => 999, 'rotaId' => 99];
        $client->request('POST', '/api/v1/sync', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer tok-sync-01',
        ], json_encode($tampered, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(409);
        $conflict = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('payload_conflict', $conflict['error']);
    }

    #[DataProvider('invalidEnvelopes')]
    public function testSyncRejectsInvalidContractEnvelopes(array $payload): void
    {
        $_ENV['EDGE_SYNC_TOKEN'] = $_SERVER['EDGE_SYNC_TOKEN'] = 'tok-contract-test';

        $client = self::createClient();
        $client->request('POST', '/api/v1/sync', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer tok-contract-test',
        ], json_encode($payload, \JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(422);
    }

    public static function invalidEnvelopes(): iterable
    {
        yield 'empty eventId' => [[
            'eventId' => '   ',
            'event' => 'passageiro_confirmado',
            'edgeId' => 'veiculo-01',
            'occurredAt' => '2026-12-18T18:00:00Z',
            'payload' => ['ok' => true],
        ]];
        yield 'non-iso occurredAt' => [[
            'eventId' => 'evt-bad-date',
            'event' => 'passageiro_confirmado',
            'edgeId' => 'veiculo-01',
            'occurredAt' => 'tomorrow',
            'payload' => ['ok' => true],
        ]];
        yield 'sequential list payload' => [[
            'eventId' => 'evt-list-payload',
            'event' => 'passageiro_confirmado',
            'edgeId' => 'veiculo-01',
            'occurredAt' => '2026-12-18T18:00:00Z',
            'payload' => [1, 2, 3],
        ]];
        yield 'unknown additional property' => [[
            'eventId' => 'evt-extra-prop',
            'event' => 'passageiro_confirmado',
            'edgeId' => 'veiculo-01',
            'occurredAt' => '2026-12-18T18:00:00Z',
            'payload' => ['ok' => true],
            'unexpectedField' => 'nope',
        ]];
        yield 'unsupported contract version' => [[
            'contractVersion' => '9.9',
            'eventId' => 'evt-bad-ver',
            'event' => 'passageiro_confirmado',
            'edgeId' => 'veiculo-01',
            'occurredAt' => '2026-12-18T18:00:00Z',
            'payload' => ['ok' => true],
        ]];
    }

    public function testSyncEventsEndpointEnforcesAuthenticationAndAuthorization(): void
    {
        $client = self::createClient();

        // Anonymous -> 401
        $client->request('GET', '/api/v1/sync/events');
        self::assertResponseStatusCodeSame(401);
        self::assertNull($client->getResponse()->headers->get('Access-Control-Allow-Origin'));

        // ROLE_USER -> 403
        $regular = $this->createUser(User::ROLE_USER);
        $client->loginUser($regular);
        $client->request('GET', '/api/v1/sync/events');
        self::assertResponseStatusCodeSame(403);

        // ROLE_ADMIN -> 200
        $admin = $this->createUser(User::ROLE_ADMIN);
        $client->loginUser($admin);
        $client->request('GET', '/api/v1/sync/events');
        self::assertResponseStatusCodeSame(200);
    }

    public function testConcurrentUniqueConstraintViolationResolvesWithoutServerError(): void
    {
        $envelope = $this->validEnvelope('evt-race-1', 'veiculo-sintetico-01');
        $request = Request::create('/api/v1/sync', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer tok-race',
        ], json_encode($envelope, \JSON_THROW_ON_ERROR));

        self::bootKernel();
        /** @var SyncEventRepository $repo */
        $repo = self::getContainer()->get(SyncEventRepository::class);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('flush')->willThrowException(
            new UniqueConstraintViolationException(new PdoException('UNIQUE constraint failed'), null)
        );

        // Case A: concurrent row has identical content -> 200 duplicate
        $connSame = $this->createStub(Connection::class);
        $connSame->method('fetchAssociative')->willReturn([
            'event_id' => 'evt-race-1',
            'event_name' => 'passageiro_confirmado',
            'edge_id' => 'veiculo-sintetico-01',
            'aggregate_type' => null,
            'aggregate_id' => null,
            'trace_id' => null,
            'payload' => json_encode(['passageiroId' => 101, 'rotaId' => 4], \JSON_THROW_ON_ERROR),
            'context' => null,
            'occurred_at' => '2026-12-18 18:00:00',
            'received_at' => '2026-12-18 18:00:01',
        ]);

        $controller = new SyncController();
        $controller->setContainer(self::getContainer());
        $controller->setApiCorsDependencies(new ApiCorsPolicy(), new RequestStack());
        $resSame = $controller->ingest(
            $request,
            new EdgeDeviceAuthenticator('', 'tok-race'),
            new SyncEnvelopeValidator(),
            $repo,
            $em,
            $connSame,
        );
        self::assertSame(200, $resSame->getStatusCode());

        // Case B: concurrent row has DIFFERENT content -> 409 payload_conflict
        $connConflict = $this->createStub(Connection::class);
        $connConflict->method('fetchAssociative')->willReturn([
            'event_id' => 'evt-race-1',
            'event_name' => 'passageiro_confirmado',
            'edge_id' => 'veiculo-sintetico-01',
            'aggregate_type' => null,
            'aggregate_id' => null,
            'trace_id' => null,
            'payload' => json_encode(['passageiroId' => 999, 'rotaId' => 99], \JSON_THROW_ON_ERROR),
            'context' => null,
            'occurred_at' => '2026-12-18 18:00:00',
            'received_at' => '2026-12-18 18:00:01',
        ]);

        $resConflict = $controller->ingest(
            $request,
            new EdgeDeviceAuthenticator('', 'tok-race'),
            new SyncEnvelopeValidator(),
            $repo,
            $em,
            $connConflict,
        );
        self::assertSame(409, $resConflict->getStatusCode());
    }

    public function testSyncIdempotencySurvivesDifferentPhpAndDatabaseTimezones(): void
    {
        $_ENV['EDGE_SYNC_TOKENS'] = $_SERVER['EDGE_SYNC_TOKENS'] = 'veiculo-sintetico-01:tok-tz-01';
        $previousTz = date_default_timezone_get();
        date_default_timezone_set('America/Sao_Paulo');

        try {
            $client = self::createClient();
            $eventId = 'evt-tz-'.bin2hex(random_bytes(4));
            $envelope = $this->validEnvelope($eventId, 'veiculo-sintetico-01');

            // 1. Ingest under America/Sao_Paulo with UTC Z timestamp -> 202 accepted
            $client->request('POST', '/api/v1/sync', [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer tok-tz-01',
            ], json_encode($envelope, \JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(202);
            $first = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

            // 2. Retry with equivalent -03:00 offset -> 200 duplicate
            $retryBr = $envelope;
            $retryBr['occurredAt'] = '2026-12-18T15:00:00-03:00';
            $client->request('POST', '/api/v1/sync', [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer tok-tz-01',
            ], json_encode($retryBr, \JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(200);
            $second = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
            self::assertSame('duplicate', $second['status']);
            self::assertSame($first['contentHash'], $second['contentHash']);

            // 3. Retry with equivalent +02:00 offset -> 200 duplicate
            $retryPlus2 = $envelope;
            $retryPlus2['occurredAt'] = '2026-12-18T20:00:00+02:00';
            $client->request('POST', '/api/v1/sync', [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer tok-tz-01',
            ], json_encode($retryPlus2, \JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(200);

            // 4. Different instant (+1s) -> 409 conflict
            $differentInstant = $envelope;
            $differentInstant['occurredAt'] = '2026-12-18T18:00:01Z';
            $client->request('POST', '/api/v1/sync', [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer tok-tz-01',
            ], json_encode($differentInstant, \JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(409);

            // 5. Event log preserves the canonical UTC instant for new events
            $admin = $this->createUser(User::ROLE_ADMIN);
            $client->loginUser($admin);
            $client->request('GET', '/api/v1/sync/events?limit=20');
            self::assertResponseStatusCodeSame(200);
            $events = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
            $loggedEvent = null;
            foreach ($events['items'] as $item) {
                if (($item['eventId'] ?? null) === $eventId) {
                    $loggedEvent = $item;
                    break;
                }
            }
            self::assertNotNull($loggedEvent);
            self::assertSame('2026-12-18T18:00:00+00:00', $loggedEvent['occurredAt']);

            // 6. Concurrent race under America/Sao_Paulo with persisted content_hash -> 200 duplicate
            $validator = new SyncEnvelopeValidator();
            $validated = $validator->validate($envelope);
            $raceRequest = Request::create('/api/v1/sync', 'POST', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer tok-tz-01',
            ], json_encode($retryBr, \JSON_THROW_ON_ERROR));

            $repo = self::getContainer()->get(SyncEventRepository::class);
            $em = $this->createStub(EntityManagerInterface::class);
            $em->method('flush')->willThrowException(
                new UniqueConstraintViolationException(new PdoException('UNIQUE constraint failed'), null)
            );
            $conn = $this->createStub(Connection::class);
            $conn->method('fetchAssociative')->willReturn([
                'event_id' => $eventId,
                'event_name' => 'passageiro_confirmado',
                'edge_id' => 'veiculo-sintetico-01',
                'aggregate_type' => null,
                'aggregate_id' => null,
                'trace_id' => null,
                'payload' => json_encode(['passageiroId' => 101, 'rotaId' => 4], \JSON_THROW_ON_ERROR),
                'context' => null,
                'occurred_at' => '2026-12-18 18:00:00',
                'received_at' => '2026-12-18 18:00:01',
                'content_hash' => $validated['contentHash'],
            ]);

            $controller = new SyncController();
            $controller->setContainer(self::getContainer());
            $controller->setApiCorsDependencies(new ApiCorsPolicy(), new RequestStack());
            $raceRes = $controller->ingest(
                $raceRequest,
                new EdgeDeviceAuthenticator('', 'tok-tz-01'),
                $validator,
                $repo,
                $em,
                $conn,
            );
            self::assertSame(200, $raceRes->getStatusCode());

            // 7. Legacy rows without content_hash use the documented UTC fallback consistently
            $legacyEvent = new SyncEvent();
            $legacyEvent->setEventId($eventId);
            $legacyEvent->setEventName('passageiro_confirmado');
            $legacyEvent->setEdgeId('veiculo-sintetico-01');
            $legacyEvent->setPayload(['passageiroId' => 101, 'rotaId' => 4]);
            $legacyEvent->setOccurredAt(new \DateTimeImmutable('2026-12-18 18:00:00', new \DateTimeZone('America/Sao_Paulo')));
            $legacyEvent->setReceivedAt(new \DateTimeImmutable('2026-12-18 18:00:01', new \DateTimeZone('America/Sao_Paulo')));
            self::assertSame($validated['contentHash'], $validator->fingerprintEntity($legacyEvent));
        } finally {
            date_default_timezone_set($previousTz);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validEnvelope(string $eventId, string $edgeId): array
    {
        return [
            'contractVersion' => '1.0',
            'eventId' => $eventId,
            'event' => 'passageiro_confirmado',
            'edgeId' => $edgeId,
            'occurredAt' => '2026-12-18T18:00:00Z',
            'payload' => [
                'passageiroId' => 101,
                'rotaId' => 4,
            ],
        ];
    }

    private function createUser(string $role): User
    {
        $user = new User();
        $user->setUsername('sync_usr_'.bin2hex(random_bytes(4)));
        $user->setFullName('Usuario Sync');
        $user->setEmail($user->getUsername().'@example.test');
        $user->setPassword('unused');
        $user->setRoles([$role]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }
}
