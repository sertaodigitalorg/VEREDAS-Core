<?php

namespace App\Api\Controller;

use App\Entity\Citizen\CitizenPersonLink;
use App\Entity\Citizen\CitizenPersonLinkAudit;
use App\Entity\Organization\Organization;
use App\Entity\User;
use App\Service\Citizen\CitizenLinkManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Portal do Cidadao endpoints: verified citizen-person links and sectoral staff validation queue.
 */
final class CitizenPortalController extends AbstractController
{
    #[Route('/api/v1/citizen/links', name: 'api_citizen_links_list', methods: ['GET'])]
    public function listCitizenLinks(
        #[CurrentUser] ?User $user,
        CitizenLinkManager $manager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $now = new \DateTimeImmutable();
        $links = $manager->listLinksForCitizen($user);

        return new JsonResponse([
            'citizen' => $user->getUserIdentifier(),
            'links' => array_map(static function (CitizenPersonLink $link) use ($now): array {
                $effectiveStatus = $link->effectiveStatusAt($now);
                $isActive = $link->isActiveAt($now);

                return [
                    'id' => $link->getId(),
                    'module' => $link->getModule(),
                    'relationshipType' => $link->getRelationshipType(),
                    'scope' => $link->getScope(),
                    'status' => $effectiveStatus,
                    'active' => $isActive,
                    // Never expose protected person identifiers for non-active links
                    'personType' => $isActive ? $link->getPersonType() : null,
                    'personId' => $isActive ? $link->getPersonId() : null,
                    'canConsult' => $isActive && $link->canConsult(),
                    'canAct' => $isActive && $link->canAct(),
                    'validUntil' => $link->getValidUntil()?->format(\DateTimeInterface::ATOM),
                ];
            }, $links),
        ], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/v1/citizen/links/request', name: 'api_citizen_links_request', methods: ['POST'])]
    public function requestCitizenLink(
        Request $request,
        #[CurrentUser] ?User $user,
        CitizenLinkManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }
        if (!in_array(User::ROLE_CIDADAO, $user->getRoles(), true)) {
            throw $this->createAccessDeniedException('A solicitacao de vinculo exige conta com ROLE_CIDADAO.');
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return new JsonResponse(['error' => 'Payload JSON invalido.'], Response::HTTP_BAD_REQUEST);
        }

        $orgId = (int) ($payload['organizationId'] ?? 0);
        $org = $orgId > 0 ? $entityManager->find(Organization::class, $orgId) : null;
        if (!$org instanceof Organization) {
            return new JsonResponse(['error' => 'Orgao informado invalido.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $link = $manager->requestLink(
                $user,
                $org,
                (string) ($payload['module'] ?? ''),
                (string) ($payload['personType'] ?? ''),
                (int) ($payload['personId'] ?? 0),
                (string) ($payload['relationshipType'] ?? ''),
                (string) ($payload['purpose'] ?? ''),
                (string) ($payload['scope'] ?? ''),
                $user,
            );
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Neutral response avoids revealing whether target registry exists to unverified callers
        return new JsonResponse([
            'id' => $link->getId(),
            'status' => $link->getStatus(),
            'message' => 'Solicitacao registrada para validacao institucional.',
        ], Response::HTTP_CREATED, ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/v1/citizen/links/{id}/resource', name: 'api_citizen_link_resource', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    public function consultLinkedResource(
        int $id,
        Request $request,
        #[CurrentUser] ?User $user,
        CitizenLinkManager $manager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $module = $request->query->getString('module');
        $personId = $request->query->getInt('personId');

        $link = $manager->assertCitizenAccess($user, $id, $module, $personId, false);

        return new JsonResponse([
            'linkId' => $link->getId(),
            'module' => $link->getModule(),
            'personType' => $link->getPersonType(),
            'personId' => $link->getPersonId(),
            'relationshipType' => $link->getRelationshipType(),
            'scope' => $link->getScope(),
            'canConsult' => $link->canConsult(),
            'canAct' => $link->canAct(),
        ], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/v1/citizen/links/{id}/action', name: 'api_citizen_link_action', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function executeLinkedAction(
        int $id,
        Request $request,
        #[CurrentUser] ?User $user,
        CitizenLinkManager $manager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return new JsonResponse(['error' => 'Payload JSON invalido.'], Response::HTTP_BAD_REQUEST);
        }

        $module = (string) ($payload['module'] ?? '');
        $personId = (int) ($payload['personId'] ?? 0);

        $link = $manager->assertCitizenAccess($user, $id, $module, $personId, true);

        return new JsonResponse([
            'accepted' => true,
            'linkId' => $link->getId(),
            'module' => $link->getModule(),
            'personId' => $link->getPersonId(),
            'scope' => $link->getScope(),
        ], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/v1/staff/citizen-links', name: 'api_staff_citizen_links_queue', methods: ['GET'])]
    public function staffQueue(
        Request $request,
        #[CurrentUser] ?User $user,
        CitizenLinkManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }

        $orgId = $request->query->getInt('organizationId');
        $module = $request->query->getString('module');
        $status = $request->query->getString('status');
        $org = $orgId > 0 ? $entityManager->find(Organization::class, $orgId) : null;
        if (!$org instanceof Organization) {
            return new JsonResponse(['error' => 'Orgao obrigatorio para consultar a fila.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $links = $manager->listStaffQueue($user, $org, $module, '' !== $status ? $status : null);

        return new JsonResponse([
            'organizationId' => $org->getId(),
            'module' => mb_strtolower(trim($module)),
            'items' => array_map(static fn (CitizenPersonLink $link): array => [
                'id' => $link->getId(),
                'userId' => $link->getUser()->getId(),
                'module' => $link->getModule(),
                'personType' => $link->getPersonType(),
                'personId' => $link->getPersonId(),
                'relationshipType' => $link->getRelationshipType(),
                'purpose' => $link->getPurpose(),
                'scope' => $link->getScope(),
                'status' => $link->getStatus(),
                'canConsult' => $link->canConsult(),
                'canAct' => $link->canAct(),
            ], $links),
        ], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/v1/staff/citizen-links/{id}/approve', name: 'api_staff_citizen_links_approve', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function approveLink(
        int $id,
        Request $request,
        #[CurrentUser] ?User $user,
        CitizenLinkManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }
        $link = $entityManager->find(CitizenPersonLink::class, $id);
        if (!$link instanceof CitizenPersonLink) {
            return new JsonResponse(['error' => 'Vinculo nao encontrado.'], Response::HTTP_NOT_FOUND);
        }

        $payload = json_decode($request->getContent(), true) ?? [];
        if (!is_array($payload)) {
            return new JsonResponse(['error' => 'Payload JSON invalido.'], Response::HTTP_BAD_REQUEST);
        }

        $validUntil = null;
        if (isset($payload['validUntil']) && '' !== (string) $payload['validUntil']) {
            try {
                $validUntil = new \DateTimeImmutable((string) $payload['validUntil']);
            } catch (\Exception) {
                return new JsonResponse(['error' => 'Data de validade invalida.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        try {
            $manager->approveLink(
                $link,
                $user,
                (bool) ($payload['canConsult'] ?? true),
                (bool) ($payload['canAct'] ?? false),
                null,
                $validUntil,
                isset($payload['purpose']) ? (string) $payload['purpose'] : null,
                isset($payload['scope']) ? (string) $payload['scope'] : null,
                isset($payload['reason']) ? (string) $payload['reason'] : null,
            );
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse(['id' => $link->getId(), 'status' => $link->getStatus()], Response::HTTP_OK);
    }

    #[Route('/api/v1/staff/citizen-links/{id}/reject', name: 'api_staff_citizen_links_reject', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function rejectLink(
        int $id,
        Request $request,
        #[CurrentUser] ?User $user,
        CitizenLinkManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }
        $link = $entityManager->find(CitizenPersonLink::class, $id);
        if (!$link instanceof CitizenPersonLink) {
            return new JsonResponse(['error' => 'Vinculo nao encontrado.'], Response::HTTP_NOT_FOUND);
        }

        $payload = json_decode($request->getContent(), true) ?? [];
        try {
            $manager->rejectLink($link, $user, (string) ($payload['reason'] ?? ''));
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse(['id' => $link->getId(), 'status' => $link->getStatus()], Response::HTTP_OK);
    }

    #[Route('/api/v1/staff/citizen-links/{id}/revoke', name: 'api_staff_citizen_links_revoke', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    public function revokeLink(
        int $id,
        Request $request,
        #[CurrentUser] ?User $user,
        CitizenLinkManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }
        $link = $entityManager->find(CitizenPersonLink::class, $id);
        if (!$link instanceof CitizenPersonLink) {
            return new JsonResponse(['error' => 'Vinculo nao encontrado.'], Response::HTTP_NOT_FOUND);
        }

        $payload = json_decode($request->getContent(), true) ?? [];
        try {
            $manager->revokeLink($link, $user, (string) ($payload['reason'] ?? ''));
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse(['id' => $link->getId(), 'status' => $link->getStatus()], Response::HTTP_OK);
    }

    #[Route('/api/v1/staff/citizen-links/{id}/history', name: 'api_staff_citizen_links_history', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    public function history(
        int $id,
        #[CurrentUser] ?User $user,
        CitizenLinkManager $manager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Autenticacao obrigatoria.'], Response::HTTP_UNAUTHORIZED);
        }
        $link = $entityManager->find(CitizenPersonLink::class, $id);
        if (!$link instanceof CitizenPersonLink) {
            return new JsonResponse(['error' => 'Vinculo nao encontrado.'], Response::HTTP_NOT_FOUND);
        }

        $entries = $manager->listHistory($user, $link);

        return new JsonResponse([
            'linkId' => $link->getId(),
            'history' => array_map(static fn (CitizenPersonLinkAudit $entry): array => [
                'action' => $entry->getAction(),
                'actor' => $entry->getActor()->getUserIdentifier(),
                'module' => $entry->getModule(),
                'purpose' => $entry->getPurpose(),
                'reason' => $entry->getReason(),
                'occurredAt' => $entry->getOccurredAt()->format(\DateTimeInterface::ATOM),
            ], $entries),
        ], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }
}
