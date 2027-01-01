<?php

namespace App\Tests\Api\Controller;

use App\Entity\Citizen\CitizenPersonLink;
use App\Entity\Organization\AuthorizationGrant;
use App\Entity\Organization\Organization;
use App\Entity\Organization\OrganizationType;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\Citizen\CitizenLinkManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CitizenLinkPortalTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    public function testCitizenSwitchesBetweenSelfAndMultipleVerifiedLinksWithStrictIsolationAndAudit(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $admin);

        $orgType = new OrganizationType('sec_cid_'.bin2hex(random_bytes(3)), 'Secretaria Cidadao');
        $healthOrg = new Organization('Secretaria Saude Cidadao', $orgType);
        $eduOrg = new Organization('Secretaria Educacao Cidadao', $orgType);
        $em->persist($orgType);
        $em->persist($healthOrg);
        $em->persist($eduOrg);

        $citizenA = $this->makeUser('cidadao_a', [User::ROLE_CIDADAO]);
        $citizenB = $this->makeUser('cidadao_b', [User::ROLE_CIDADAO]);
        $healthStaff = $this->makeUser('equipe_saude', [User::ROLE_MANAGER]);
        $eduStaff = $this->makeUser('equipe_edu', [User::ROLE_MANAGER]);
        $em->persist($citizenA);
        $em->persist($citizenB);
        $em->persist($healthStaff);
        $em->persist($eduStaff);

        $em->persist(new AuthorizationGrant(
            $healthStaff,
            $healthOrg,
            CitizenLinkManager::GRANT_ACTION_MANAGE,
            CitizenPersonLink::MODULE_HEALTH,
            CitizenLinkManager::GRANT_RESOURCE_CITIZEN_LINK,
            $admin,
        ));
        $em->persist(new AuthorizationGrant(
            $eduStaff,
            $eduOrg,
            CitizenLinkManager::GRANT_ACTION_MANAGE,
            CitizenPersonLink::MODULE_EDUCATION,
            CitizenLinkManager::GRANT_RESOURCE_CITIZEN_LINK,
            $admin,
        ));
        $em->flush();

        // 1. Anonymous user cannot access citizen or staff endpoints
        $this->client->request('GET', '/api/v1/citizen/links');
        self::assertResponseStatusCodeSame(401);
        $this->client->request('GET', '/api/v1/staff/citizen-links?organizationId='.$healthOrg->getId().'&module=health');
        self::assertResponseStatusCodeSame(401);

        // 2. Internal ROLE_ADMIN without ROLE_CIDADAO/link cannot access citizen portal
        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/v1/citizen/links');
        self::assertResponseStatusCodeSame(403);

        // 3. Citizen A requests 3 links: self (health), dependent patient (health, consult only), dependent student (education, can act)
        $this->client->loginUser($citizenA);
        $selfLinkId = $this->requestLink($healthOrg->getId(), 'health', 'patient', 101, 'self', 'Acompanhar propria viagem', 'sanitary_transport');
        $depHealthLinkId = $this->requestLink($healthOrg->getId(), 'health', 'patient', 102, 'guardian', 'Acompanhar viagem do dependente', 'sanitary_transport');
        $depEduLinkId = $this->requestLink($eduOrg->getId(), 'education', 'student', 201, 'guardian', 'Acompanhar embarque escolar', 'school_transport');
        $rejectedLinkId = $this->requestLink($healthOrg->getId(), 'health', 'patient', 103, 'authorized_third_party', 'Solicitacao sem comprovante', 'sanitary_transport');

        // Pending link cannot access protected resource and hides personId in listing
        $this->client->request('GET', '/api/v1/citizen/links');
        self::assertResponseIsSuccessful();
        $listBefore = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertCount(4, $listBefore['links']);
        self::assertSame('pending', $listBefore['links'][0]['status']);
        self::assertNull($listBefore['links'][0]['personId']);

        $this->client->request('GET', '/api/v1/citizen/links/'.$selfLinkId.'/resource?module=health&personId=101');
        self::assertResponseStatusCodeSame(403);

        // 4. Cross-module staff isolation: Education staff CANNOT approve Health link or view Health queue
        $this->client->loginUser($eduStaff);
        $this->client->request('GET', '/api/v1/staff/citizen-links?organizationId='.$healthOrg->getId().'&module=health');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/api/v1/staff/citizen-links/'.$selfLinkId.'/approve', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['canConsult' => true, 'canAct' => true]));
        self::assertResponseStatusCodeSame(403);

        // 5. Health staff approves self (canAct=true) & dependent (canConsult=true, canAct=false), and rejects link #4
        $this->client->loginUser($healthStaff);
        $this->client->request('GET', '/api/v1/staff/citizen-links?organizationId='.$healthOrg->getId().'&module=health&status=pending');
        self::assertResponseIsSuccessful();
        $queue = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertCount(3, $queue['items']);

        $this->client->request('POST', '/api/v1/staff/citizen-links/'.$selfLinkId.'/approve', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'canConsult' => true,
            'canAct' => true,
            'validUntil' => (new \DateTimeImmutable('+30 days'))->format(\DateTimeInterface::ATOM),
            'reason' => 'Identidade conferida presencialmente',
        ]));
        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/api/v1/staff/citizen-links/'.$depHealthLinkId.'/approve', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'canConsult' => true,
            'canAct' => false,
            'validUntil' => (new \DateTimeImmutable('+30 days'))->format(\DateTimeInterface::ATOM),
            'reason' => 'Apenas consulta autorizada',
        ]));
        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/api/v1/staff/citizen-links/'.$rejectedLinkId.'/reject', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'reason' => 'Documentacao insuficiente',
        ]));
        self::assertResponseIsSuccessful();

        // Education staff approves education dependent link (canAct=true)
        $this->client->loginUser($eduStaff);
        $this->client->request('POST', '/api/v1/staff/citizen-links/'.$depEduLinkId.'/approve', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'canConsult' => true,
            'canAct' => true,
            'reason' => 'Responsavel legal confirmado na escola',
        ]));
        self::assertResponseIsSuccessful();

        // 6. Citizen A switches across self + Health dependent + Education dependent
        $this->client->loginUser($citizenA);
        $this->client->request('GET', '/api/v1/citizen/links/'.$selfLinkId.'/resource?module=health&personId=101');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/v1/citizen/links/'.$depHealthLinkId.'/resource?module=health&personId=102');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/v1/citizen/links/'.$depEduLinkId.'/resource?module=education&personId=201');
        self::assertResponseIsSuccessful();

        // Rejected link remains blocked
        $this->client->request('GET', '/api/v1/citizen/links/'.$rejectedLinkId.'/resource?module=health&personId=103');
        self::assertResponseStatusCodeSame(403);

        // Tampering personId or module is blocked (403)
        $this->client->request('GET', '/api/v1/citizen/links/'.$depHealthLinkId.'/resource?module=health&personId=999');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/api/v1/citizen/links/'.$depHealthLinkId.'/resource?module=education&personId=102');
        self::assertResponseStatusCodeSame(403);

        // Consult-only permission is insufficient for action (403), while canAct=true succeeds (200)
        $this->client->request('POST', '/api/v1/citizen/links/'.$depHealthLinkId.'/action', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'module' => 'health',
            'personId' => 102,
        ]));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/api/v1/citizen/links/'.$depEduLinkId.'/action', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'module' => 'education',
            'personId' => 201,
        ]));
        self::assertResponseIsSuccessful();

        // 7. Citizen B cannot access Citizen A's links
        $this->client->loginUser($citizenB);
        $this->client->request('GET', '/api/v1/citizen/links/'.$selfLinkId.'/resource?module=health&personId=101');
        self::assertResponseStatusCodeSame(403);

        // 8. Revocation immediately blocks access and records full audit trail
        $this->client->loginUser($healthStaff);
        $this->client->request('POST', '/api/v1/staff/citizen-links/'.$depHealthLinkId.'/revoke', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'reason' => 'Revogacao solicitada pelo titular',
        ]));
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/v1/staff/citizen-links/'.$depHealthLinkId.'/history');
        self::assertResponseIsSuccessful();
        $history = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(['requested', 'approved', 'revoked'], array_column($history['history'], 'action'));
        self::assertSame($healthStaff->getUserIdentifier(), $history['history'][1]['actor']);
        self::assertSame($healthStaff->getUserIdentifier(), $history['history'][2]['actor']);

        $this->client->loginUser($citizenA);
        $this->client->request('GET', '/api/v1/citizen/links/'.$depHealthLinkId.'/resource?module=health&personId=102');
        self::assertResponseStatusCodeSame(403);
    }

    private function makeUser(string $prefix, array $roles): User
    {
        $user = new User();
        $username = $prefix.'_'.bin2hex(random_bytes(3));
        $user->setUsername($username);
        $user->setFullName('Usuario Sintetico '.$prefix);
        $user->setEmail($username.'@example.test');
        $user->setPassword('unused');
        $user->setRoles($roles);

        return $user;
    }

    private function requestLink(
        int $orgId,
        string $module,
        string $personType,
        int $personId,
        string $relationshipType,
        string $purpose,
        string $scope,
    ): int {
        $this->client->request('POST', '/api/v1/citizen/links/request', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'organizationId' => $orgId,
            'module' => $module,
            'personType' => $personType,
            'personId' => $personId,
            'relationshipType' => $relationshipType,
            'purpose' => $purpose,
            'scope' => $scope,
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return (int) $data['id'];
    }
}
