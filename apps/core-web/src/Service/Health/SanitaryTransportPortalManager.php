<?php

namespace App\Service\Health;

use App\Entity\Health\SanitaryTransport;
use App\Entity\Health\SanitaryTransportAccessAudit;
use App\Entity\Health\SanitaryTransportAccessGrant;
use App\Entity\Health\SanitaryTransportCompanion;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Repository\AuthorizationGrantRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Manages companions (separate from portal access), per-trip portal grants,
 * filtered operational views (zero clinical/other-passenger PII), and audit trail.
 */
final class SanitaryTransportPortalManager
{
    public const GRANT_ACTION_MANAGE = 'manage';
    public const GRANT_MODULE_HEALTH = 'health';
    public const GRANT_RESOURCE_SANITARY_TRANSPORT = 'sanitary_transport';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuthorizationGrantRepository $grants,
    ) {
    }

    public function registerCompanion(
        SanitaryTransport $transport,
        Organization $organization,
        User $staffActor,
        string $fullName,
        string $relationshipDeclared,
        ?string $documentNumber = null,
        ?string $notes = null,
        ?\DateTimeImmutable $at = null,
    ): SanitaryTransportCompanion {
        $at ??= new \DateTimeImmutable();
        $this->assertStaffCanManage($staffActor, $organization, $at);

        $companion = new SanitaryTransportCompanion(
            $transport,
            $fullName,
            $relationshipDeclared,
            $staffActor,
            $documentNumber,
            $notes,
            $at,
        );

        $this->entityManager->persist($companion);
        $this->entityManager->flush();

        return $companion;
    }

    /**
     * @param list<string> $allowedFields
     */
    public function grantTripAccess(
        SanitaryTransport $transport,
        User $beneficiaryUser,
        Organization $organization,
        User $staffActor,
        string $accessRole,
        string $purpose,
        array $allowedFields = SanitaryTransportAccessGrant::OPERATIONAL_ALLOWED_FIELDS,
        ?\DateTimeImmutable $validFrom = null,
        ?\DateTimeImmutable $validUntil = null,
        ?\DateTimeImmutable $at = null,
    ): SanitaryTransportAccessGrant {
        $at ??= new \DateTimeImmutable();
        $this->assertStaffCanManage($staffActor, $organization, $at);

        $grant = new SanitaryTransportAccessGrant(
            $transport,
            $beneficiaryUser,
            $organization,
            $accessRole,
            $purpose,
            $allowedFields,
            $staffActor,
            $validFrom,
            $validUntil,
            $at,
        );

        $audit = new SanitaryTransportAccessAudit(
            $transport,
            $grant,
            $staffActor,
            SanitaryTransportAccessAudit::ACTION_GRANTED,
            $grant->getPurpose(),
            sprintf('Papel=%s; Campos=%s', $grant->getAccessRole(), implode(',', $grant->getAllowedFields())),
            $at,
        );

        $this->entityManager->persist($grant);
        $this->entityManager->persist($audit);
        $this->entityManager->flush();

        return $grant;
    }

    public function revokeTripAccess(
        SanitaryTransportAccessGrant $grant,
        User $staffActor,
        string $reason,
        ?\DateTimeImmutable $at = null,
    ): SanitaryTransportAccessGrant {
        $at ??= new \DateTimeImmutable();
        $this->assertStaffCanManage($staffActor, $grant->getOrganization(), $at);

        $grant->revoke($staffActor, $reason, $at);
        $audit = new SanitaryTransportAccessAudit(
            $grant->getTransport(),
            $grant,
            $staffActor,
            SanitaryTransportAccessAudit::ACTION_REVOKED,
            $grant->getPurpose(),
            $reason,
            $at,
        );

        $this->entityManager->persist($audit);
        $this->entityManager->flush();

        return $grant;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAuthorizedTripsForUser(User $viewer, ?\DateTimeImmutable $at = null): array
    {
        $at ??= new \DateTimeImmutable();
        $grants = $this->entityManager->getRepository(SanitaryTransportAccessGrant::class)->findBy(
            ['user' => $viewer],
            ['id' => 'ASC'],
        );

        $trips = [];
        foreach ($grants as $grant) {
            if (!$grant->isActiveAt($at)) {
                continue;
            }
            $trips[] = $this->serializeOperationalTrip($grant->getTransport(), $grant);
        }

        return $trips;
    }

    /**
     * @return array<string, mixed>
     */
    public function consultAuthorizedTrip(User $viewer, SanitaryTransport $transport, ?\DateTimeImmutable $at = null): array
    {
        $at ??= new \DateTimeImmutable();
        $grants = $this->entityManager->getRepository(SanitaryTransportAccessGrant::class)->findBy(
            ['user' => $viewer, 'transport' => $transport],
            ['id' => 'DESC'],
        );

        $activeGrant = null;
        foreach ($grants as $candidate) {
            if ($candidate->isActiveAt($at)) {
                $activeGrant = $candidate;
                break;
            }
        }

        if (!$activeGrant instanceof SanitaryTransportAccessGrant) {
            $deniedAudit = new SanitaryTransportAccessAudit(
                $transport,
                null,
                $viewer,
                SanitaryTransportAccessAudit::ACTION_DENIED,
                'Consulta de viagem sem concessao ativa',
                'Acesso bloqueado: sem concessao vigente para esta conta/viagem',
                $at,
            );
            $this->entityManager->persist($deniedAudit);
            $this->entityManager->flush();

            throw new AccessDeniedException('Acesso negado: conta sem concessao ativa para esta viagem.');
        }

        $audit = new SanitaryTransportAccessAudit(
            $transport,
            $activeGrant,
            $viewer,
            SanitaryTransportAccessAudit::ACTION_CONSULTED,
            $activeGrant->getPurpose(),
            sprintf('Papel=%s', $activeGrant->getAccessRole()),
            $at,
        );
        $this->entityManager->persist($audit);
        $this->entityManager->flush();

        return $this->serializeOperationalTrip($transport, $activeGrant);
    }

    /**
     * @return list<SanitaryTransportAccessAudit>
     */
    public function listTripAudit(
        SanitaryTransport $transport,
        Organization $organization,
        User $staffActor,
        ?\DateTimeImmutable $at = null,
    ): array {
        $at ??= new \DateTimeImmutable();
        $this->assertStaffCanManage($staffActor, $organization, $at);

        return $this->entityManager->getRepository(SanitaryTransportAccessAudit::class)->findBy(
            ['transport' => $transport],
            ['occurredAt' => 'ASC', 'id' => 'ASC'],
        );
    }

    /**
     * Returns ONLY operational fields explicitly allowed by the active grant.
     * Never exposes clinical records, diagnosis, patient documents, or other passengers.
     *
     * @return array<string, mixed>
     */
    private function serializeOperationalTrip(SanitaryTransport $transport, SanitaryTransportAccessGrant $grant): array
    {
        $allowed = $grant->getAllowedFields();
        $allOperational = [
            'transportDate' => $transport->getTransportDate()->format('Y-m-d'),
            'origin' => $transport->getOrigin(),
            'destination' => $transport->getDestination(),
            'vehicle' => $transport->getVehicle(),
            'priority' => $transport->getPriority(),
            'status' => $transport->isActive() ? 'Ativo' : 'Encerrado',
        ];

        $fields = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $allOperational)) {
                $fields[$key] = $allOperational[$key];
            }
        }

        return [
            'tripId' => $transport->getId(),
            'grantId' => $grant->getId(),
            'accessRole' => $grant->getAccessRole(),
            'validUntil' => $grant->getValidUntil()?->format(\DateTimeInterface::ATOM),
            'fields' => $fields,
        ];
    }

    public function assertStaffCanManage(User $actor, Organization $organization, \DateTimeImmutable $at): void
    {
        if (in_array(User::ROLE_ADMIN, $actor->getRoles(), true)) {
            return;
        }

        $hasGrant = $this->grants->hasActiveExactGrant(
            $actor,
            $organization,
            self::GRANT_ACTION_MANAGE,
            self::GRANT_MODULE_HEALTH,
            self::GRANT_RESOURCE_SANITARY_TRANSPORT,
            $at,
        );

        if (!$hasGrant) {
            throw new AccessDeniedException('Operacao exige autorizacao setorial ativa no modulo Saude.');
        }
    }
}
