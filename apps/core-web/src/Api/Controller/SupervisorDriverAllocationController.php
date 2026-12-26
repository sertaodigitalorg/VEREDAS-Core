<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Api\Controller;

use App\Entity\Operations\Driver;
use App\Entity\Operations\DriverAllocation;
use App\Entity\Operations\Vehicle;
use App\Entity\Organization\Organization;
use App\Repository\DriverAllocationRepository;
use App\Service\AuthorizationGrantManager;
use App\Service\DriverAllocationManager;
use App\Service\SupervisorSessionAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/supervisor/driver-allocations')]
final class SupervisorDriverAllocationController extends ApiController
{
    public function __construct(
        private readonly string $supervisorPwaOrigin,
        private readonly string $managerPwaOrigin,
    ) {
    }

    #[Route('', name: 'api_supervisor_driver_allocation_list', methods: ['GET', 'OPTIONS'])]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
        DriverAllocationRepository $allocations,
        AuthorizationGrantManager $grants,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }
        $actor = $authenticator->findValidSession($request, $entityManager)?->getSupervisor();
        if (null === $actor || !$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Sessão inválida ou origem não autorizada.'], 401);
        }
        $organizationId = $request->query->getInt('organizationId');
        $organization = $entityManager->find(Organization::class, $organizationId);
        if (null === $organization || !$organization->isActive()) {
            return $this->response($request, ['message' => 'Informe uma organização ativa.'], 422);
        }
        $canSee = $grants->isGranted($actor, $organization, 'driver_allocation_request', 'operations', 'driver')
            || $grants->isGranted($actor, $organization, 'driver_allocation_approve', 'operations', 'driver')
            || $grants->isGranted($actor, $organization, 'driver_allocation_revoke', 'operations', 'driver');
        if (!$canSee) {
            return $this->response($request, ['message' => 'Sem autorização nesta organização.'], 403);
        }
        $activeAt = $request->query->getString('activeAt');
        $at = '' === $activeAt ? null : $this->date($activeAt);
        if ('' !== $activeAt && null === $at) {
            return $this->response($request, ['message' => 'Data de consulta inválida.'], 422);
        }

        return $this->response($request, [
            'allocations' => array_map($this->serialize(...), $allocations->findVisibleFor($organization, $at)),
        ]);
    }

    #[Route('', name: 'api_supervisor_driver_allocation_create', methods: ['POST'])]
    public function create(
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
        DriverAllocationManager $manager,
    ): JsonResponse {
        $actor = $authenticator->findValidSession($request, $entityManager)?->getSupervisor();
        if (null === $actor || !$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Sessão inválida ou origem não autorizada.'], 401);
        }
        $payload = json_decode($request->getContent(), true);
        if (!\is_array($payload)
            || !\is_int($payload['destinationOrganizationId'] ?? null)
            || !\is_int($payload['driverId'] ?? null)
            || !\is_string($payload['startsAt'] ?? null)
            || !\is_string($payload['endsAt'] ?? null)
            || !\is_string($payload['reason'] ?? null)
            || (null !== ($payload['vehicleId'] ?? null) && !\is_int($payload['vehicleId']))
        ) {
            return $this->response($request, ['message' => 'Dados de alocação inválidos.'], 422);
        }
        $destination = $entityManager->find(Organization::class, $payload['destinationOrganizationId']);
        $driver = $entityManager->find(Driver::class, $payload['driverId']);
        $vehicle = null !== ($payload['vehicleId'] ?? null)
            ? $entityManager->find(Vehicle::class, $payload['vehicleId'])
            : null;
        $startsAt = $this->date($payload['startsAt']);
        $endsAt = $this->date($payload['endsAt']);
        if (null === $destination || null === $driver || null === $startsAt || null === $endsAt
            || (null !== $payload['vehicleId'] && null === $vehicle)
        ) {
            return $this->response($request, ['message' => 'Organização, motorista, veículo ou período inválido.'], 422);
        }

        try {
            $allocation = $manager->request(
                $destination,
                $driver,
                $vehicle,
                $startsAt,
                $endsAt,
                $payload['reason'],
                $actor,
            );
        } catch (\DomainException $exception) {
            return $this->response($request, ['message' => $exception->getMessage()], 409);
        }

        return $this->response($request, ['allocation' => $this->serialize($allocation)], 201);
    }

    #[Route('/{allocationId}/{decision}', name: 'api_supervisor_driver_allocation_decide', requirements: [
        'allocationId' => '[1-9][0-9]*', 'decision' => 'approve|reject|revoke',
    ], methods: ['POST', 'OPTIONS'])]
    public function decide(
        int $allocationId,
        string $decision,
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
        DriverAllocationManager $manager,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }
        $actor = $authenticator->findValidSession($request, $entityManager)?->getSupervisor();
        $allocation = $entityManager->find(DriverAllocation::class, $allocationId);
        if (null === $actor || !$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Sessão inválida ou origem não autorizada.'], 401);
        }
        if (null === $allocation) {
            return $this->response($request, ['message' => 'Alocação não encontrada.'], 404);
        }
        try {
            match ($decision) {
                'approve' => $manager->approve($allocation, $actor),
                'reject' => $manager->reject($allocation, $actor),
                'revoke' => $manager->revoke($allocation, $actor),
                default => throw new \DomainException('Decisão inválida.'),
            };
        } catch (\DomainException $exception) {
            return $this->response($request, ['message' => $exception->getMessage()], 409);
        }

        return $this->response($request, ['allocation' => $this->serialize($allocation)]);
    }

    /** @return array<string, mixed> */
    private function serialize(DriverAllocation $allocation): array
    {
        return [
            'id' => $allocation->getId(),
            'sourceOrganizationId' => $allocation->getSourceOrganization()->getId(),
            'destinationOrganizationId' => $allocation->getDestinationOrganization()->getId(),
            'driverId' => $allocation->getDriver()->getId(),
            'vehicleId' => $allocation->getVehicle()?->getId(),
            'startsAt' => $allocation->getStartsAt()->format(\DATE_ATOM),
            'endsAt' => $allocation->getEndsAt()->format(\DATE_ATOM),
            'reason' => $allocation->getReason(),
            'status' => $allocation->getStatus(),
            'approverId' => $allocation->getApprover()?->getId(),
            'revokedAt' => $allocation->getRevokedAt()?->format(\DATE_ATOM),
        ];
    }

    private function date(string $value): ?\DateTimeImmutable
    {
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    private function preflight(Request $request): JsonResponse
    {
        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem não autorizada.'], 403);
        }

        return $this->response($request, [], 204);
    }

    private function hasAllowedOrigin(Request $request): bool
    {
        return \in_array($request->headers->get('Origin'), [$this->supervisorPwaOrigin, $this->managerPwaOrigin], true);
    }

    /** @param array<string, mixed> $payload */
    private function response(Request $request, array $payload, int $status = 200): JsonResponse
    {
        $response = $this->json($payload, $status);
        if ($this->hasAllowedOrigin($request)) {
            $response->headers->set('Access-Control-Allow-Origin', $request->headers->get('Origin'));
            $response->headers->set('Access-Control-Allow-Methods', 'GET,POST,OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type,Authorization');
            $response->headers->set('Vary', 'Origin');
        }

        return $response;
    }
}
