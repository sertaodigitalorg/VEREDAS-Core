<?php

namespace App\Tests\Api\Controller;

use App\Entity\Health\HealthUnit;
use App\Entity\Health\Patient;
use App\Entity\Health\SanitaryTransport;
use App\Entity\Organization\AuthorizationGrant;
use App\Entity\Organization\Organization;
use App\Entity\Organization\OrganizationType;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\Health\SanitaryTransportPortalManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SanitaryTransportPortalTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    public function testPatientGuardianThirdPartyCompanionSeparationAndAudit(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $admin);

        $orgType = new OrganizationType('sec_hst_'.bin2hex(random_bytes(3)), 'Secretaria Saude Viagem');
        $healthOrg = new Organization('Secretaria Saude Piloto', $orgType);
        $em->persist($orgType);
        $em->persist($healthOrg);

        $unit = new HealthUnit();
        $unit->setUnitName('UBS Centro Sintetica');
        $unit->setCnesCode('CNES-001');
        $unit->setUnitType('UBS');
        $unit->setAddress('Rua Sintetica, 10');
        $unit->setStatus('Ativo');
        $em->persist($unit);

        // Minor patient & adult patient without any user account (central registers trip without patient login)
        $minorPatient = new Patient();
        $minorPatient->setFullName('Paciente Menor Sintetico');
        $minorPatient->setDocumentNumber('DOC-MINOR-001');
        $minorPatient->setBirthDate(new \DateTimeImmutable('2016-05-10'));
        $minorPatient->setReferenceUnit($unit);
        $minorPatient->setStatus('Ativo');
        $em->persist($minorPatient);

        $adultNoAccount = new Patient();
        $adultNoAccount->setFullName('Paciente Adulto Sem Conta');
        $adultNoAccount->setDocumentNumber('DOC-ADULT-002');
        $adultNoAccount->setBirthDate(new \DateTimeImmutable('1955-08-20'));
        $adultNoAccount->setReferenceUnit($unit);
        $adultNoAccount->setStatus('Ativo');
        $em->persist($adultNoAccount);

        $minorTrip = new SanitaryTransport();
        $minorTrip->setPatient($minorPatient);
        $minorTrip->setOrigin('UBS Centro Sintetica');
        $minorTrip->setDestination('Hospital Regional Sintetico');
        $minorTrip->setTransportDate(new \DateTimeImmutable('2026-12-29'));
        $minorTrip->setVehicle('Ambulancia 01');
        $minorTrip->setPriority('Alta');
        $em->persist($minorTrip);

        // Adult trip registered by staff without any portal account for the patient
        $adultTrip = new SanitaryTransport();
        $adultTrip->setPatient($adultNoAccount);
        $adultTrip->setOrigin('Domicilio Sintetico');
        $adultTrip->setDestination('Clinica Especializada Sintetica');
        $adultTrip->setTransportDate(new \DateTimeImmutable('2026-12-29'));
        $adultTrip->setVehicle('Van Saude 02');
        $adultTrip->setPriority('Normal');
        $em->persist($adultTrip);

        $healthStaff = $this->makeUser('equipe_saude_77', [User::ROLE_MANAGER]);
        $guardianUser = $this->makeUser('responsavel_menor', [User::ROLE_USER]);
        $thirdPartyUser = $this->makeUser('terceiro_autorizado', [User::ROLE_USER]);
        $companionOnlyUser = $this->makeUser('acompanhante_sem_acesso', [User::ROLE_USER]);
        $em->persist($healthStaff);
        $em->persist($guardianUser);
        $em->persist($thirdPartyUser);
        $em->persist($companionOnlyUser);

        $em->persist(new AuthorizationGrant(
            $healthStaff,
            $healthOrg,
            SanitaryTransportPortalManager::GRANT_ACTION_MANAGE,
            SanitaryTransportPortalManager::GRANT_MODULE_HEALTH,
            SanitaryTransportPortalManager::GRANT_RESOURCE_SANITARY_TRANSPORT,
            $admin,
        ));
        $em->flush();

        // 1. Anonymous user blocked (401)
        $this->client->request('GET', '/api/v1/health/portal/trips');
        self::assertResponseStatusCodeSame(401);

        // 2. Staff registers guardian as companion AND grants guardian portal access to minorTrip;
        //    registers companionOnlyUser as companion WITHOUT granting portal access;
        //    grants thirdPartyUser limited operational fields on adultTrip (no diagnosis/clinical/patient doc)
        $this->client->loginUser($healthStaff);

        $this->client->request('POST', '/api/v1/health/transports/'.$minorTrip->getId().'/companions', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'organizationId' => $healthOrg->getId(),
            'fullName' => 'Responsavel Legal Sintetico',
            'relationshipDeclared' => 'Mae',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);
        $compData = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertFalse($compData['grantsPortalAccess']);

        $this->client->request('POST', '/api/v1/health/transports/'.$minorTrip->getId().'/companions', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'organizationId' => $healthOrg->getId(),
            'fullName' => 'Acompanhante Sem Concessao',
            'relationshipDeclared' => 'Tio',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);

        $this->client->request('POST', '/api/v1/health/transports/'.$minorTrip->getId().'/access-grants', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'organizationId' => $healthOrg->getId(),
            'userId' => $guardianUser->getId(),
            'accessRole' => 'guardian',
            'purpose' => 'Responsavel legal acompanha viagem de menor',
            'allowedFields' => ['transportDate', 'origin', 'destination', 'status', 'diagnosis', 'medicalRecord'],
            'validUntil' => (new \DateTimeImmutable('+2 days'))->format(\DateTimeInterface::ATOM),
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);
        $guardianGrant = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        // Clinical fields stripped by allowlist
        self::assertNotContains('diagnosis', $guardianGrant['allowedFields']);
        self::assertNotContains('medicalRecord', $guardianGrant['allowedFields']);

        $this->client->request('POST', '/api/v1/health/transports/'.$adultTrip->getId().'/access-grants', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'organizationId' => $healthOrg->getId(),
            'userId' => $thirdPartyUser->getId(),
            'accessRole' => 'authorized_third_party',
            'purpose' => 'Apoio de embarque para paciente adulto sem conta',
            'allowedFields' => ['transportDate', 'origin', 'status'],
            'validUntil' => (new \DateTimeImmutable('+1 day'))->format(\DateTimeInterface::ATOM),
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);
        $thirdPartyGrantId = (int) (json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR)['id']);

        // 3. Guardian consults minorTrip (200), sees operational fields only, CANNOT access adultTrip (403)
        $this->client->loginUser($guardianUser);
        $this->client->request('GET', '/api/v1/health/portal/trips');
        self::assertResponseIsSuccessful();
        $list = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertCount(1, $list['trips']);
        self::assertSame($minorTrip->getId(), $list['trips'][0]['tripId']);

        $this->client->request('GET', '/api/v1/health/portal/trips/'.$minorTrip->getId());
        self::assertResponseIsSuccessful();
        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('DOC-MINOR-001', $body);
        self::assertStringNotContainsString('Paciente Adulto Sem Conta', $body);

        $this->client->request('GET', '/api/v1/health/portal/trips/'.$adultTrip->getId());
        self::assertResponseStatusCodeSame(403);

        // 4. Companion without grant gets 403
        $this->client->loginUser($companionOnlyUser);
        $this->client->request('GET', '/api/v1/health/portal/trips/'.$minorTrip->getId());
        self::assertResponseStatusCodeSame(403);

        // 5. Third-party sees ONLY allowedFields on adultTrip (no destination/vehicle), and revocation blocks immediately
        $this->client->loginUser($thirdPartyUser);
        $this->client->request('GET', '/api/v1/health/portal/trips/'.$adultTrip->getId());
        self::assertResponseIsSuccessful();
        $tpTrip = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(['transportDate', 'origin', 'status'], array_keys($tpTrip['fields']));

        $this->client->loginUser($healthStaff);
        $this->client->request('POST', '/api/v1/health/transports/'.$adultTrip->getId().'/access-grants/'.$thirdPartyGrantId.'/revoke', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'reason' => 'Viagem encerrada e concessao revogada',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        $this->client->loginUser($thirdPartyUser);
        $this->client->request('GET', '/api/v1/health/portal/trips/'.$adultTrip->getId());
        self::assertResponseStatusCodeSame(403);

        // 6. Staff verifies full audit trail on adultTrip (granted, consulted, revoked, denied)
        $this->client->loginUser($healthStaff);
        $this->client->request('GET', '/api/v1/health/transports/'.$adultTrip->getId().'/access-audit?organizationId='.$healthOrg->getId());
        self::assertResponseIsSuccessful();
        $audit = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertContains('granted', array_column($audit['audit'], 'action'));
        self::assertContains('consulted', array_column($audit['audit'], 'action'));
        self::assertContains('revoked', array_column($audit['audit'], 'action'));
        self::assertContains('denied', array_column($audit['audit'], 'action'));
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
}
