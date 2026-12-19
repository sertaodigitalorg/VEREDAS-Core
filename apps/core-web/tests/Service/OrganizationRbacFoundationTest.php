<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Service;

use App\Entity\Operations\Supervisor;
use App\Entity\Organization\AuthorizationGrant;
use App\Entity\User;
use App\Service\AuthorizationGrantManager;
use App\Service\OrganizationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class OrganizationRbacFoundationTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private OrganizationManager $organizations;
    private AuthorizationGrantManager $grants;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->organizations = self::getContainer()->get(OrganizationManager::class);
        $this->grants = self::getContainer()->get(AuthorizationGrantManager::class);
    }

    public function testHierarchyKeepsPeriodsAndRejectsCyclesAndActiveChildren(): void
    {
        $author = $this->user('admin.organizacao');
        $type = $this->organizations->createType('secretaria', 'Secretaria municipal');
        $health = $this->organizations->create('Saúde', $type, null, $author);
        $school = $this->organizations->create('Escola', $type, $health, $author);
        $department = $this->organizations->create('Setor escolar', $type, $school, $author);

        try {
            $this->organizations->changeParent($health, $department, $author);
            self::fail('Ciclo deveria ser rejeitado.');
        } catch (\DomainException) {
            self::assertNull($health->getParent());
        }
        $this->organizations->changeParent($department, $health, $author);
        $history = $this->entityManager->getRepository('App\Entity\Organization\OrganizationParentPeriod')
            ->findBy(['organization' => $department], ['id' => 'ASC']);
        self::assertCount(2, $history);
        self::assertSame($health->getId(), $history[1]->getParent()?->getId());
        self::assertSame($history[0]->getValidUntil(), $history[1]->getValidFrom());
        self::assertNull($history[1]->getValidUntil());

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('filhas ativas');
        $this->organizations->inactivate($health);
    }

    public function testGrantRequiresOneActiveCompleteExactScope(): void
    {
        $author = $this->user('gestor.rbac');
        $subject = $this->user('supervisor.rbac');
        $type = $this->organizations->createType('unidade', 'Unidade');
        $health = $this->organizations->create('Saúde RBAC', $type, null, $author);
        $education = $this->organizations->create('Educação RBAC', $type, null, $author);

        self::assertFalse($this->grants->isGranted($subject, $health, 'driver_create', 'operations', 'driver'));
        $this->grants->grant($subject, $health, 'driver_create', 'education', 'driver', $author);
        $this->grants->grant($subject, $health, 'driver_edit', 'operations', 'driver', $author);
        self::assertFalse($this->grants->isGranted($subject, $health, 'driver_create', 'operations', 'driver'));

        $grant = $this->grants->grant(
            $subject,
            $health,
            'driver_create',
            'operations',
            'driver',
            $author,
            new \DateTimeImmutable('-1 minute'),
        );
        self::assertTrue($this->grants->isGranted($subject, $health, 'driver_create', 'operations', 'driver'));
        self::assertFalse($this->grants->isGranted($subject, $education, 'driver_create', 'operations', 'driver'));

        $supervisor = new Supervisor();
        $supervisor->setUser($subject);
        self::assertTrue($this->grants->isSupervisorGranted(
            $supervisor,
            $health,
            'driver_create',
            'operations',
            'driver',
        ));
        $this->grants->revoke($grant, $author);
        self::assertFalse($this->grants->isGranted($subject, $health, 'driver_create', 'operations', 'driver'));
    }

    public function testExpiredGrantIsRejectedAndDuplicateActiveScopeIsNotComposed(): void
    {
        $author = $this->user('admin.vigencia');
        $subject = $this->user('usuario.vigencia');
        $type = $this->organizations->createType('setor', 'Setor');
        $organization = $this->organizations->create('Setor de vigência', $type, null, $author);
        $expired = new AuthorizationGrant(
            $subject,
            $organization,
            'read',
            'education',
            'student',
            $author,
            new \DateTimeImmutable('-2 minutes'),
            new \DateTimeImmutable('-1 minute'),
        );
        $this->entityManager->persist($expired);
        $this->entityManager->flush();
        self::assertFalse($this->grants->isGranted($subject, $organization, 'read', 'education', 'student'));

        $this->grants->grant($subject, $organization, 'read', 'education', 'student', $author);
        $this->expectException(\DomainException::class);
        $this->grants->grant($subject, $organization, 'read', 'education', 'student', $author);
    }

    private function user(string $username): User
    {
        $user = new User();
        $user->setFullName('Usuário '.$username);
        $user->setUsername($username);
        $user->setEmail($username.'@example.test');
        $user->setPassword('not-used');
        $user->setRoles([User::ROLE_MANAGER]);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
