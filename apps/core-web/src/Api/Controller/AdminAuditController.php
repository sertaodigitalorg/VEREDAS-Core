<?php

declare(strict_types=1);

namespace App\Api\Controller;

use App\Entity\Operations\OperationalAuditEvent;
use App\Entity\User;
use App\Service\OperationalAuditLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/admin/audit-events')]
#[IsGranted(User::ROLE_ADMIN)]
final class AdminAuditController extends ApiController
{
    #[Route('', name: 'api_admin_audit_event_list', methods: ['GET'])]
    public function index(Request $request, OperationalAuditLogger $logger): JsonResponse
    {
        $category = $request->query->getString('category', '');
        $outcome = $request->query->getString('outcome', '');
        $limit = $request->query->getInt('limit', 50);

        $events = $logger->recent(
            '' !== $category ? $category : null,
            '' !== $outcome ? $outcome : null,
            $limit,
        );

        $response = $this->json([
            'events' => array_map(static fn (OperationalAuditEvent $event): array => [
                'id' => $event->getId(),
                'category' => $event->getCategory(),
                'action' => $event->getAction(),
                'actor' => $event->getActor(),
                'scope' => $event->getScope(),
                'resourceType' => $event->getResourceType(),
                'resourceId' => $event->getResourceId(),
                'outcome' => $event->getOutcome(),
                'metadata' => $event->getMetadata(),
                'occurredAt' => $event->getOccurredAt()->format(\DATE_ATOM),
            ], $events),
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
