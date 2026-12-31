<?php

namespace App\Tests\Api\Controller;

use App\Entity\Education\ClassGroup;
use App\Entity\Education\School;
use App\Entity\Education\SchoolLine;
use App\Entity\Education\Shift;
use App\Entity\Education\Student;
use App\Entity\Education\StudentPortalGrant;
use App\Entity\Organization\AuthorizationGrant;
use App\Entity\Organization\Organization;
use App\Entity\Organization\OrganizationType;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\Education\EducationTransportPortalManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class EducationTransportPortalTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    public function testBoardingTrackingAbsenceIdempotencyDelayedSyncRevocationAndIsolation(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $admin);

        $orgType = new OrganizationType('sec_edu_78_'.bin2hex(random_bytes(3)), 'Secretaria Educacao');
        $eduOrgA = new Organization('Secretaria Educacao A', $orgType);
        $eduOrgB = new Organization('Secretaria Educacao B', $orgType);
        $em->persist($orgType);
        $em->persist($eduOrgA);
        $em->persist($eduOrgB);

        $school = new School();
        $school->setUnitName('Escola Municipal Sintetica');
        $school->setInepCode('INEP-001');
        $school->setNetwork('Municipal');
        $em->persist($school);

        $shift = new Shift();
        $shift->setName('Manha');
        $shift->setStartTime('07:00');
        $shift->setEndTime('11:30');
        $shift->setJourneyType('Regular');
        $em->persist($shift);

        $classGroup = new ClassGroup();
        $classGroup->setCode('5A');
        $classGroup->setSchool($school);
        $classGroup->setStage('Fundamental I');
        $classGroup->setShift($shift);
        $classGroup->setCapacity(30);
        $em->persist($classGroup);

        $studentA = new Student();
        $studentA->setCodeInternal('ALU-001');
        $studentA->setFullName('Aluno Sintetico A');
        $studentA->setBirthDate(new \DateTimeImmutable('2015-03-10'));
        $studentA->setSchool($school);
        $studentA->setClassGroup($classGroup);
        $studentA->setShift($shift);
        $studentA->setEnrollmentStatus('Matriculado');
        $em->persist($studentA);

        $studentB = new Student();
        $studentB->setCodeInternal('ALU-002');
        $studentB->setFullName('Aluno Sintetico B');
        $studentB->setBirthDate(new \DateTimeImmutable('2015-04-12'));
        $studentB->setSchool($school);
        $studentB->setClassGroup($classGroup);
        $studentB->setShift($shift);
        $studentB->setEnrollmentStatus('Matriculado');
        $em->persist($studentB);

        $lineA = new SchoolLine();
        $lineA->setLineCode('LINHA-01');
        $lineA->setDescription('Rota Zona Rural Norte');
        $lineA->setSchool($school);
        $em->persist($lineA);

        $consultOnlyGuardian = $this->makeUser('resp_consulta', [User::ROLE_USER]);
        $actionGuardian = $this->makeUser('resp_acao', [User::ROLE_USER]);
        $otherGuardian = $this->makeUser('resp_outro', [User::ROLE_USER]);
        $staffOrgA = $this->makeUser('equipe_edu_a', [User::ROLE_MANAGER]);
        $staffOrgB = $this->makeUser('equipe_edu_b', [User::ROLE_MANAGER]);
        $em->persist($consultOnlyGuardian);
        $em->persist($actionGuardian);
        $em->persist($otherGuardian);
        $em->persist($staffOrgA);
        $em->persist($staffOrgB);

        $em->persist(new StudentPortalGrant($consultOnlyGuardian, $studentA, $eduOrgA, true, false, $admin));
        $actionGrant = new StudentPortalGrant($actionGuardian, $studentA, $eduOrgA, true, true, $admin);
        $em->persist($actionGrant);
        $em->persist(new StudentPortalGrant($otherGuardian, $studentB, $eduOrgA, true, true, $admin));

        $em->persist(new AuthorizationGrant(
            $staffOrgA,
            $eduOrgA,
            EducationTransportPortalManager::GRANT_ACTION_MANAGE,
            EducationTransportPortalManager::GRANT_MODULE_EDUCATION,
            EducationTransportPortalManager::GRANT_RESOURCE_SCHOOL_TRANSPORT,
            $admin,
        ));
        $em->persist(new AuthorizationGrant(
            $staffOrgB,
            $eduOrgB,
            EducationTransportPortalManager::GRANT_ACTION_MANAGE,
            EducationTransportPortalManager::GRANT_MODULE_EDUCATION,
            EducationTransportPortalManager::GRANT_RESOURCE_SCHOOL_TRANSPORT,
            $admin,
        ));
        $em->flush();

        // 1. Consult-only guardian reads studentA (pending_update when no events), blocked on studentB (403) and blocked from reporting absence (403)
        $this->client->loginUser($consultOnlyGuardian);
        $this->client->request('GET', '/api/v1/education/portal/students/'.$studentA->getId().'/transport?date=2027-02-10');
        self::assertResponseIsSuccessful();
        $initial = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('pending_update', $initial['updateStatus']);
        self::assertFalse($initial['canAct']);

        $this->client->request('GET', '/api/v1/education/portal/students/'.$studentB->getId().'/transport?date=2027-02-10');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/api/v1/education/portal/students/'.$studentA->getId().'/absence-notices', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'schoolLineId' => $lineA->getId(),
            'date' => '2027-02-10',
            'leg' => 'outbound',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(403);

        // 2. Action guardian reports outbound, return, and both; repeating same request is idempotent (no duplicate)
        $this->client->loginUser($actionGuardian);
        $this->client->request('POST', '/api/v1/education/portal/students/'.$studentA->getId().'/absence-notices', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'schoolLineId' => $lineA->getId(),
            'date' => '2027-02-10',
            'leg' => 'outbound',
            'reason' => 'Consulta medica matutina',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);
        $firstNotice = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertFalse($firstNotice['duplicate']);
        self::assertSame('active', $firstNotice['status']);

        // Repeating exact same notice returns 200 duplicate with same ID
        $this->client->request('POST', '/api/v1/education/portal/students/'.$studentA->getId().'/absence-notices', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'schoolLineId' => $lineA->getId(),
            'date' => '2027-02-10',
            'leg' => 'outbound',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(200);
        $dupNotice = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertTrue($dupNotice['duplicate']);
        self::assertSame($firstNotice['id'], $dupNotice['id']);

        // Return and both legs supported; invalid leg -> 422; tampered studentId -> 403
        $this->client->request('POST', '/api/v1/education/portal/students/'.$studentA->getId().'/absence-notices', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'schoolLineId' => $lineA->getId(),
            'date' => '2027-02-11',
            'leg' => 'return',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);

        $this->client->request('POST', '/api/v1/education/portal/students/'.$studentA->getId().'/absence-notices', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'schoolLineId' => $lineA->getId(),
            'date' => '2027-02-12',
            'leg' => 'both',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);

        $this->client->request('POST', '/api/v1/education/portal/students/'.$studentA->getId().'/absence-notices', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'schoolLineId' => $lineA->getId(),
            'date' => '2027-02-12',
            'leg' => 'invalid_leg',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(422);

        $this->client->request('POST', '/api/v1/education/portal/students/'.$studentA->getId().'/absence-notices', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'studentId' => $studentB->getId(),
            'schoolLineId' => $lineA->getId(),
            'date' => '2027-02-12',
            'leg' => 'outbound',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(403);

        // 3. Delayed offline sync of actual boarding event reconciles notice WITHOUT overriding boarding or changing enrollmentStatus
        $this->client->loginUser($staffOrgA);
        $this->client->request('POST', '/api/v1/education/staff/boarding-events', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'organizationId' => $eduOrgA->getId(),
            'studentId' => $studentA->getId(),
            'schoolLineId' => $lineA->getId(),
            'date' => '2027-02-10',
            'leg' => 'outbound',
            'eventType' => 'boarded',
            'occurredAt' => '2027-02-10T06:45:00-03:00',
            'syncedAt' => '2027-02-10T07:15:00-03:00',
            'sourceEventId' => 'edge-board-evt-001',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);
        $boardRes = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertTrue($boardRes['delayedSync']);
        self::assertSame(1, $boardRes['reconciledNotices']);

        // Resending same sourceEventId is idempotent
        $this->client->request('POST', '/api/v1/education/staff/boarding-events', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'organizationId' => $eduOrgA->getId(),
            'studentId' => $studentA->getId(),
            'schoolLineId' => $lineA->getId(),
            'date' => '2027-02-10',
            'leg' => 'outbound',
            'eventType' => 'boarded',
            'occurredAt' => '2027-02-10T06:45:00-03:00',
            'syncedAt' => '2027-02-10T07:15:00-03:00',
            'sourceEventId' => 'edge-board-evt-001',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(200);

        // Staff org A lists notices; staff org B is blocked (403)
        $this->client->request('GET', '/api/v1/education/staff/absence-notices?organizationId='.$eduOrgA->getId().'&schoolLineId='.$lineA->getId().'&date=2027-02-10&leg=outbound');
        self::assertResponseIsSuccessful();
        $staffList = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertCount(1, $staffList['items']);
        self::assertSame('reconciled_with_boarding', $staffList['items'][0]['status']);

        $this->client->loginUser($staffOrgB);
        $this->client->request('GET', '/api/v1/education/staff/absence-notices?organizationId='.$eduOrgA->getId().'&schoolLineId='.$lineA->getId().'&date=2027-02-10');
        self::assertResponseStatusCodeSame(403);

        // 4. Guardian sees both boarding event (available, delayedSync=true) and reconciled notice; student enrollmentStatus untouched
        $this->client->loginUser($actionGuardian);
        $this->client->request('GET', '/api/v1/education/portal/students/'.$studentA->getId().'/transport?date=2027-02-10&leg=outbound');
        self::assertResponseIsSuccessful();
        $after = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('available', $after['updateStatus']);
        self::assertCount(1, $after['events']);
        self::assertSame('boarded', $after['events'][0]['eventType']);
        self::assertSame('reconciled_with_boarding', $after['absenceNotices'][0]['status']);

        $freshEm = static::getContainer()->get(EntityManagerInterface::class);
        $reloadedStudent = $freshEm->find(Student::class, $studentA->getId());
        self::assertInstanceOf(Student::class, $reloadedStudent);
        self::assertSame('Matriculado', $reloadedStudent->getEnrollmentStatus());

        // 5. Revoking guardian grant immediately blocks access (403)
        $managedGrant = $freshEm->find(StudentPortalGrant::class, $actionGrant->getId());
        $managedAdmin = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(StudentPortalGrant::class, $managedGrant);
        self::assertInstanceOf(User::class, $managedAdmin);
        $managedGrant->revoke($managedAdmin, new \DateTimeImmutable('-1 second'));
        $freshEm->flush();

        $this->client->loginUser($actionGuardian);
        $this->client->request('GET', '/api/v1/education/portal/students/'.$studentA->getId().'/transport?date=2027-02-10');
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
}
