<?php

namespace App\Service\Citizen;

use App\Entity\Citizen\CitizenPersonLink;
use App\Entity\Citizen\CitizenPersonLinkAudit;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Repository\AuthorizationGrantRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Manages verified citizen-to-person links (Health & Education) with strict
 * sectoral authorization, per-request access checks, and append-only audit trail.
 */
final class CitizenLinkManager
{
    public const GRANT_ACTION_MANAGE = 'manage';
    public const GRANT_RESOURCE_CITIZEN_LINK = 'citizen_link';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuthorizationGrantRepository $grants,
    ) {
    }

    public function requestLink(
        User $citizen,
        Organization $organization,
        string $module,
        string $personType,
        int $personId,
        string $relationshipType,
        string $purpose,
        string $scope,
        ?User $actor = null,
        ?\DateTimeImmutable $now = null,
    ): CitizenPersonLink {
        $now ??= new \DateTimeImmutable();
        $assistedBy = null !== $actor && $actor->getId() !== $citizen->getId() ? $actor : null;

        $link = new CitizenPersonLink(
            $citizen,
            $organization,
            $module,
            $personType,
            $personId,
            $relationshipType,
            $purpose,
            $scope,
            $assistedBy,
            $now,
        );

        $audit = new CitizenPersonLinkAudit(
            $link,
            $actor ?? $citizen,
            CitizenPersonLinkAudit::ACTION_REQUESTED,
            $link->getPurpose(),
            null !== $assistedBy ? 'Cadastro assistido por equipe' : 'Solicitacao registrada pelo cidadao',
            $now,
        );

        $this->entityManager->persist($link);
        $this->entityManager->persist($audit);
        $this->entityManager->flush();

        return $link;
    }

    public function approveLink(
        CitizenPersonLink $link,
        User $staffActor,
        bool $canConsult,
        bool $canAct,
        ?\DateTimeImmutable $validFrom = null,
        ?\DateTimeImmutable $validUntil = null,
        ?string $purpose = null,
        ?string $scope = null,
        ?string $reason = null,
        ?\DateTimeImmutable $at = null,
    ): CitizenPersonLink {
        $at ??= new \DateTimeImmutable();
        $this->assertStaffCanManage($staffActor, $link->getOrganization(), $link->getModule(), $at);

        $link->approve($staffActor, $canConsult, $canAct, $validFrom, $validUntil, $purpose, $scope, $reason, $at);
        $audit = new CitizenPersonLinkAudit(
            $link,
            $staffActor,
            CitizenPersonLinkAudit::ACTION_APPROVED,
            $link->getPurpose(),
            $reason,
            $at,
        );

        $this->entityManager->persist($audit);
        $this->entityManager->flush();

        return $link;
    }

    public function rejectLink(
        CitizenPersonLink $link,
        User $staffActor,
        string $reason,
        ?\DateTimeImmutable $at = null,
    ): CitizenPersonLink {
        $at ??= new \DateTimeImmutable();
        $this->assertStaffCanManage($staffActor, $link->getOrganization(), $link->getModule(), $at);

        $link->reject($staffActor, $reason, $at);
        $audit = new CitizenPersonLinkAudit(
            $link,
            $staffActor,
            CitizenPersonLinkAudit::ACTION_REJECTED,
            $link->getPurpose(),
            $reason,
            $at,
        );

        $this->entityManager->persist($audit);
        $this->entityManager->flush();

        return $link;
    }

    public function revokeLink(
        CitizenPersonLink $link,
        User $staffActor,
        string $reason,
        ?\DateTimeImmutable $at = null,
    ): CitizenPersonLink {
        $at ??= new \DateTimeImmutable();
        $this->assertStaffCanManage($staffActor, $link->getOrganization(), $link->getModule(), $at);

        $link->revoke($staffActor, $reason, $at);
        $audit = new CitizenPersonLinkAudit(
            $link,
            $staffActor,
            CitizenPersonLinkAudit::ACTION_REVOKED,
            $link->getPurpose(),
            $reason,
            $at,
        );

        $this->entityManager->persist($audit);
        $this->entityManager->flush();

        return $link;
    }

    /**
     * @return list<CitizenPersonLink>
     */
    public function listLinksForCitizen(User $citizen): array
    {
        if (!in_array(User::ROLE_CIDADAO, $citizen->getRoles(), true)) {
            throw new AccessDeniedException('A area do cidadao exige conta com ROLE_CIDADAO.');
        }

        return $this->entityManager->getRepository(CitizenPersonLink::class)->findBy(
            ['user' => $citizen],
            ['id' => 'ASC'],
        );
    }

    /**
     * Enforces per-request citizen link authorization.
     * Even internal roles (e.g. ROLE_ADMIN) cannot bypass link ownership or ROLE_CIDADAO.
     */
    public function assertCitizenAccess(
        User $citizen,
        int $linkId,
        string $expectedModule,
        int $expectedPersonId,
        bool $requireAct = false,
        ?\DateTimeImmutable $at = null,
    ): CitizenPersonLink {
        $at ??= new \DateTimeImmutable();

        if (!in_array(User::ROLE_CIDADAO, $citizen->getRoles(), true)) {
            throw new AccessDeniedException('Acesso ao portal do cidadao exige ROLE_CIDADAO.');
        }

        $link = $this->entityManager->find(CitizenPersonLink::class, $linkId);
        if (!$link instanceof CitizenPersonLink || $link->getUser()->getId() !== $citizen->getId()) {
            throw new AccessDeniedException('Vinculo nao autorizado para esta conta.');
        }

        if (!$link->isActiveAt($at)) {
            throw new AccessDeniedException('Vinculo inativo, pendente, expirado ou revogado.');
        }

        if (mb_strtolower(trim($expectedModule)) !== $link->getModule() || $expectedPersonId !== $link->getPersonId()) {
            throw new AccessDeniedException('Identificador de pessoa ou modulo incompatível com o vinculo autorizado.');
        }

        if ($requireAct) {
            if (!$link->canAct()) {
                throw new AccessDeniedException('Permissao de consulta nao autoriza acoes em nome de outra pessoa.');
            }
        } elseif (!$link->canConsult()) {
            throw new AccessDeniedException('Vinculo nao possui permissao de consulta.');
        }

        return $link;
    }

    /**
     * @return list<CitizenPersonLink>
     */
    public function listStaffQueue(
        User $staffActor,
        Organization $organization,
        string $module,
        ?string $status = null,
        ?\DateTimeImmutable $at = null,
    ): array {
        $at ??= new \DateTimeImmutable();
        $module = mb_strtolower(trim($module));
        $this->assertStaffCanManage($staffActor, $organization, $module, $at);

        $criteria = [
            'organization' => $organization,
            'module' => $module,
        ];
        if (null !== $status && '' !== trim($status)) {
            $criteria['status'] = mb_strtolower(trim($status));
        }

        return $this->entityManager->getRepository(CitizenPersonLink::class)->findBy(
            $criteria,
            ['id' => 'ASC'],
        );
    }

    /**
     * @return list<CitizenPersonLinkAudit>
     */
    public function listHistory(
        User $staffActor,
        CitizenPersonLink $link,
        ?\DateTimeImmutable $at = null,
    ): array {
        $at ??= new \DateTimeImmutable();
        $this->assertStaffCanManage($staffActor, $link->getOrganization(), $link->getModule(), $at);

        return $this->entityManager->getRepository(CitizenPersonLinkAudit::class)->findBy(
            ['link' => $link],
            ['occurredAt' => 'ASC', 'id' => 'ASC'],
        );
    }

    public function assertStaffCanManage(
        User $actor,
        Organization $organization,
        string $module,
        \DateTimeImmutable $at,
    ): void {
        if (in_array(User::ROLE_ADMIN, $actor->getRoles(), true)) {
            return;
        }

        $hasGrant = $this->grants->hasActiveExactGrant(
            $actor,
            $organization,
            self::GRANT_ACTION_MANAGE,
            $module,
            self::GRANT_RESOURCE_CITIZEN_LINK,
            $at,
        );

        if (!$hasGrant) {
            throw new AccessDeniedException('Operacao exige autorizacao setorial ativa no orgao e modulo do vinculo.');
        }
    }
}
