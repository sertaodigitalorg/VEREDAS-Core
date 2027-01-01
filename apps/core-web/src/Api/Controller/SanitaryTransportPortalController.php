<?php

namespace App\Api\Controller;

use App\Entity\Health\SanitaryTransport;
use App\Entity\Health\SanitaryTransportAccessAudit;
use App\Entity\Health\SanitaryTransportAccessGrant;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Service\Health\SanitaryTransportPortalManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Portal Saude endpoints for tracking sanitary transport trips, registering companions
 * (separate from portal access), and managing revocable third-party/guardian trip grants.
 */
final class SanitaryTransportPortalController extends AbstractController
{
    #[Route('/api/v1/health/portal/trips', name: 'api_health_portal_trips_list', methods: ['GET'])]
    public function listTrips(
        #[CurrentUser] ?User $user,
        SanitaryTransportPortalManager $manager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        return new JsonResponse([
            'trips' => $manager->listAuthorizedTripsForUser($user),
        ], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/v1/health/portal/trips/{id}', name: 'api_health_portal_trips_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    public function showTrip(
        int $id,
        #[CurrentUser] ?User $user,
        SanitaryTransportPortalManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $transport = $entityManager->find(SanitaryTransport::class, $id);
        if (!$transport instanceof SanitaryTransport) {
            throw $this->createAccessDeniedException('Acesso negado a esta viagem.');
        }

        return new JsonResponse(
            $manager->consultAuthorizedTrip($user, $transport),
            Response::HTTP_OK,
            ['Cache-Control' => 'no-store'],
        );
    }

    #[Route('/api/v1/health/transports/{id}/companions', name: 'api_health_transport_companion_create', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function createCompanion(
        int $id,
        Request $request,
        #[CurrentUser] ?User $user,
        SanitaryTransportPortalManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $transport = $entityManager->find(SanitaryTransport::class, $id);
        if (!$transport instanceof SanitaryTransport) {
            return new JsonResponse(['error' => 'Viagem nao encontrada.'], Response::HTTP_NOT_FOUND);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return new JsonResponse(['error' => 'Payload JSON invalido.'], Response::HTTP_BAD_REQUEST);
        }

        $org = $entityManager->find(Organization::class, (int) ($payload['organizationId'] ?? 0));
        if (!$org instanceof Organization) {
            return new JsonResponse(['error' => 'Orgao obrigatorio.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $companion = $manager->registerCompanion(
                $transport,
                $org,
                $user,
                (string) ($payload['fullName'] ?? ''),
                (string) ($payload['relationshipDeclared'] ?? ''),
                isset($payload['documentNumber']) ? (string) $payload['documentNumber'] : null,
                isset($payload['notes']) ? (string) $payload['notes'] : null,
            );
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse([
            'id' => $companion->getId(),
            'tripId' => $transport->getId(),
            'grantsPortalAccess' => false,
        ], Response::HTTP_CREATED);
    }

    #[Route('/api/v1/health/transports/{id}/access-grants', name: 'api_health_transport_grant_create', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function createGrant(
        int $id,
        Request $request,
        #[CurrentUser] ?User $user,
        SanitaryTransportPortalManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $transport = $entityManager->find(SanitaryTransport::class, $id);
        if (!$transport instanceof SanitaryTransport) {
            return new JsonResponse(['error' => 'Viagem nao encontrada.'], Response::HTTP_NOT_FOUND);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return new JsonResponse(['error' => 'Payload JSON invalido.'], Response::HTTP_BAD_REQUEST);
        }

        $org = $entityManager->find(Organization::class, (int) ($payload['organizationId'] ?? 0));
        $beneficiary = $entityManager->find(User::class, (int) ($payload['userId'] ?? 0));
        if (!$org instanceof Organization || !$beneficiary instanceof User) {
            return new JsonResponse(['error' => 'Orgao e conta beneficiaria sao obrigatorios.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validUntil = null;
        if (isset($payload['validUntil']) && '' !== (string) $payload['validUntil']) {
            try {
                $validUntil = new \DateTimeImmutable((string) $payload['validUntil']);
            } catch (\Exception) {
                return new JsonResponse(['error' => 'Data de validade invalida.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        $allowedFields = is_array($payload['allowedFields'] ?? null)
            ? $payload['allowedFields']
            : SanitaryTransportAccessGrant::OPERATIONAL_ALLOWED_FIELDS;

        try {
            $grant = $manager->grantTripAccess(
                $transport,
                $beneficiary,
                $org,
                $user,
                (string) ($payload['accessRole'] ?? ''),
                (string) ($payload['purpose'] ?? ''),
                $allowedFields,
                null,
                $validUntil,
            );
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse([
            'id' => $grant->getId(),
            'tripId' => $transport->getId(),
            'allowedFields' => $grant->getAllowedFields(),
        ], Response::HTTP_CREATED);
    }

    #[Route('/api/v1/health/transports/{id}/access-grants/{grantId}/revoke', name: 'api_health_transport_grant_revoke', requirements: ['id' => Requirement::POSITIVE_INT, 'grantId' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function revokeGrant(
        int $id,
        int $grantId,
        Request $request,
        #[CurrentUser] ?User $user,
        SanitaryTransportPortalManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $grant = $entityManager->find(SanitaryTransportAccessGrant::class, $grantId);
        if (!$grant instanceof SanitaryTransportAccessGrant || $grant->getTransport()->getId() !== $id) {
            return new JsonResponse(['error' => 'Concessao nao encontrada para esta viagem.'], Response::HTTP_NOT_FOUND);
        }

        $payload = json_decode($request->getContent(), true) ?? [];
        try {
            $manager->revokeTripAccess($grant, $user, (string) ($payload['reason'] ?? ''));
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse(['id' => $grant->getId(), 'revoked' => true], Response::HTTP_OK);
    }

    #[Route('/api/v1/health/transports/{id}/access-audit', name: 'api_health_transport_audit', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    public function listAudit(
        int $id,
        Request $request,
        #[CurrentUser] ?User $user,
        SanitaryTransportPortalManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $transport = $entityManager->find(SanitaryTransport::class, $id);
        $org = $entityManager->find(Organization::class, $request->query->getInt('organizationId'));
        if (!$transport instanceof SanitaryTransport || !$org instanceof Organization) {
            return new JsonResponse(['error' => 'Viagem e orgao sao obrigatorios.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $entries = $manager->listTripAudit($transport, $org, $user);

        return new JsonResponse([
            'tripId' => $transport->getId(),
            'audit' => array_map(static fn (SanitaryTransportAccessAudit $e): array => [
                'action' => $e->getAction(),
                'actor' => $e->getActor()->getUserIdentifier(),
                'purpose' => $e->getPurpose(),
                'reason' => $e->getReason(),
                'occurredAt' => $e->getOccurredAt()->format(\DateTimeInterface::ATOM),
            ], $entries),
        ], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }
}
