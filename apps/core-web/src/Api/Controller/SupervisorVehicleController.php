<?php

namespace App\Api\Controller;

use App\Entity\Operations\Vehicle;
use App\Service\SupervisorSessionAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/supervisor/vehicles')]
final class SupervisorVehicleController extends ApiController
{
    public function __construct(
        private readonly string $supervisorPwaOrigin,
        private readonly string $managerPwaOrigin,
    ) {
    }

    #[Route('', name: 'api_supervisor_vehicle_list', methods: ['GET', 'OPTIONS'])]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        if (null === $authenticator->findValidSession($request, $entityManager)) {
            return $this->response($request, ['message' => 'Sessao de supervisor invalida ou expirada.'], 401);
        }

        $vehicles = $entityManager->getRepository(Vehicle::class)->createQueryBuilder('vehicle')
            ->orderBy('vehicle.plate', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->response($request, [
            'vehicles' => array_map(static fn (Vehicle $vehicle): array => [
                'id' => $vehicle->getId(),
                'plate' => $vehicle->getPlate(),
                'prefix' => $vehicle->getPrefix(),
                'model' => $vehicle->getModel(),
                'capacity' => $vehicle->getCapacity(),
                'accessible' => $vehicle->isAccessible(),
                'operationalStatus' => $vehicle->getOperationalStatus(),
            ], $vehicles),
        ]);
    }

    #[Route('', name: 'api_supervisor_vehicle_create', methods: ['POST', 'OPTIONS'])]
    public function create(
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        $session = $authenticator->findValidSession($request, $entityManager);
        if (null === $session) {
            return $this->response($request, ['message' => 'Sessao de supervisor invalida ou expirada.'], 401);
        }

        $isManager = $session->getSupervisor()->canManageOperations();

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)
            || !is_string($payload['plate'] ?? null)
            || !is_string($payload['model'] ?? null)
            || !is_int($payload['capacity'] ?? null)
            || !is_bool($payload['accessible'] ?? null)
        ) {
            return $this->response($request, ['message' => 'Preencha os dados obrigatorios do veiculo.'], 400);
        }

        $plate = mb_strtoupper(trim($payload['plate']));
        $prefix = is_string($payload['prefix'] ?? null) ? trim($payload['prefix']) : '';
        $model = trim($payload['model']);
        $capacity = $payload['capacity'];
        $accessible = $payload['accessible'];
        $operationalStatus = is_string($payload['operationalStatus'] ?? null)
            ? trim($payload['operationalStatus'])
            : 'Ativo';
        $operator = is_string($payload['operator'] ?? null) ? trim($payload['operator']) : '';

        if ('' === $plate || mb_strlen($plate) > 20
            || mb_strlen($prefix) > 40
            || '' === $model || mb_strlen($model) > 120
            || $capacity < 1 || $capacity > 999
            || mb_strlen($operationalStatus) > 40
            || mb_strlen($operator) > 255
        ) {
            return $this->response($request, ['message' => 'Confira os dados do veiculo.'], 422);
        }

        $vehicles = $entityManager->getRepository(Vehicle::class);
        if (null !== $vehicles->findOneBy(['plate' => $plate])) {
            return $this->response($request, ['message' => 'Ja existe um veiculo com essa placa.'], 409);
        }

        $vehicle = new Vehicle();
        $vehicle->setPlate($plate);
        $vehicle->setPrefix('' !== $prefix ? $prefix : null);
        $vehicle->setModel($model);
        $vehicle->setCapacity($capacity);
        $vehicle->setAccessible($accessible);
        $vehicle->setOperationalStatus($isManager ? $operationalStatus : 'Pendente de validacao');
        $vehicle->setIsActive($isManager);

        $entityManager->persist($vehicle);
        try {
            $entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->response($request, ['message' => 'Ja existe um veiculo com essa placa.'], 409);
        }

        return $this->response($request, [
            'message' => $isManager ? 'Veiculo cadastrado com sucesso.' : 'Veiculo cadastrado e enviado para validacao do gestor.',
            'pendingApproval' => !$isManager,
            'vehicle' => [
                'id' => $vehicle->getId(),
                'plate' => $vehicle->getPlate(),
                'prefix' => $vehicle->getPrefix(),
                'model' => $vehicle->getModel(),
                'capacity' => $vehicle->getCapacity(),
                'accessible' => $vehicle->isAccessible(),
                'operationalStatus' => $vehicle->getOperationalStatus(),
            ],
        ], 201);
    }

    private function preflight(Request $request): JsonResponse
    {
        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        return $this->response($request, [], 204);
    }

    private function hasAllowedOrigin(Request $request): bool
    {
        return in_array($request->headers->get('Origin'), [$this->supervisorPwaOrigin, $this->managerPwaOrigin], true);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function response(Request $request, array $payload, int $status = 200): JsonResponse
    {
        $response = $this->json($payload, $status);
        $response->headers->set('Cache-Control', 'no-store');

        if ($this->hasAllowedOrigin($request)) {
            $response->headers->set('Access-Control-Allow-Origin', $request->headers->get('Origin'));
            $response->headers->set('Access-Control-Allow-Methods', 'GET,POST,OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type,Authorization');
            $response->headers->set('Vary', 'Origin');
        }

        return $response;
    }
}
