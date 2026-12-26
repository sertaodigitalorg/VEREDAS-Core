<?php

declare(strict_types=1);

namespace App\Api\Controller;

use App\Entity\Operations\Driver;
use App\Entity\Operations\OperationalIdentifier;
use App\Entity\Operations\Vehicle;
use App\Service\OperationalIdentifierManager;
use App\Service\SupervisorSessionAuthenticator;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Authenticated operational API for revokable QR/NFC/RFID identifiers.
 * Identifiers NEVER replace session authentication.
 */
#[Route('/api/v1/supervisor/identifiers')]
final class SupervisorIdentifierController extends ApiController
{
    public function __construct(
        private readonly string $supervisorPwaOrigin,
        private readonly string $managerPwaOrigin,
    ) {
    }

    #[Route('', name: 'api_supervisor_identifier_list', methods: ['GET', 'OPTIONS'])]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
        OperationalIdentifierManager $manager,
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

        $qb = $entityManager->getRepository(OperationalIdentifier::class)->createQueryBuilder('i')
            ->orderBy('i.id', 'DESC');

        if ($request->query->getInt('vehicleId') > 0) {
            $qb->andWhere('IDENTITY(i.vehicle) = :vehicleId')
                ->setParameter('vehicleId', $request->query->getInt('vehicleId'));
        }
        if ($request->query->getInt('driverId') > 0) {
            $qb->andWhere('IDENTITY(i.driver) = :driverId')
                ->setParameter('driverId', $request->query->getInt('driverId'));
        }

        /** @var list<OperationalIdentifier> $items */
        $items = $qb->getQuery()->getResult();

        return $this->response($request, [
            'identifiers' => array_map(
                fn (OperationalIdentifier $id): array => $this->serialize($id, $manager),
                $items,
            ),
        ]);
    }

    #[Route('', name: 'api_supervisor_identifier_create', methods: ['POST', 'OPTIONS'])]
    public function create(
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
        OperationalIdentifierManager $manager,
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
        if (!$session->getSupervisor()->canManageOperations()) {
            return $this->response($request, ['message' => 'Apenas gestores ou administradores podem associar identificadores.'], 403);
        }

        $payload = json_decode($request->getContent(), true);
        if (!\is_array($payload) || !\is_string($payload['type'] ?? null) || !\is_string($payload['subjectType'] ?? null)) {
            return $this->response($request, ['message' => 'Informe tipo (QR/NFC/RFID) e alvo (vehicle/driver).'], 400);
        }

        $code = \is_string($payload['code'] ?? null) ? $payload['code'] : null;
        $label = \is_string($payload['label'] ?? null) ? $payload['label'] : null;
        $issuedBy = $session->getSupervisor()->getUsername();

        try {
            if (OperationalIdentifier::SUBJECT_VEHICLE === $payload['subjectType']) {
                $vehicle = $entityManager->find(Vehicle::class, (int) ($payload['subjectId'] ?? 0));
                if (!$vehicle instanceof Vehicle) {
                    return $this->response($request, ['message' => 'Veiculo nao encontrado.'], 404);
                }
                $identifier = $manager->issueForVehicle($vehicle, $payload['type'], $code, $label, $issuedBy);
            } elseif (OperationalIdentifier::SUBJECT_DRIVER === $payload['subjectType']) {
                $driver = $entityManager->find(Driver::class, (int) ($payload['subjectId'] ?? 0));
                if (!$driver instanceof Driver) {
                    return $this->response($request, ['message' => 'Motorista nao encontrado.'], 404);
                }
                $identifier = $manager->issueForDriver($driver, $payload['type'], $code, $label, $issuedBy);
            } else {
                return $this->response($request, ['message' => 'Alvo invalido. Use vehicle ou driver.'], 422);
            }
        } catch (\InvalidArgumentException $e) {
            return $this->response($request, ['message' => $e->getMessage()], 422);
        } catch (UniqueConstraintViolationException) {
            return $this->response($request, ['message' => 'Este codigo de identificador ja esta associado.'], 409);
        }

        return $this->response($request, [
            'message' => 'Identificador associado com sucesso.',
            'authenticationGranted' => false,
            'identifier' => $this->serialize($identifier, $manager),
        ], 201);
    }

    #[Route('/{id}/revoke', name: 'api_supervisor_identifier_revoke', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST', 'OPTIONS'])]
    public function revoke(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
        OperationalIdentifierManager $manager,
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
        if (!$session->getSupervisor()->canManageOperations()) {
            return $this->response($request, ['message' => 'Apenas gestores ou administradores podem revogar identificadores.'], 403);
        }

        $identifier = $entityManager->find(OperationalIdentifier::class, $id);
        if (!$identifier instanceof OperationalIdentifier) {
            return $this->response($request, ['message' => 'Identificador nao encontrado.'], 404);
        }

        $payload = json_decode($request->getContent(), true);
        $reason = \is_array($payload) && \is_string($payload['reason'] ?? null) ? $payload['reason'] : '';

        try {
            $manager->revoke($identifier, $reason, $session->getSupervisor()->getUsername());
        } catch (\InvalidArgumentException $e) {
            return $this->response($request, ['message' => $e->getMessage()], 422);
        }

        return $this->response($request, [
            'message' => 'Identificador revogado com sucesso.',
            'identifier' => $this->serialize($identifier, $manager),
        ]);
    }

    #[Route('/resolve', name: 'api_supervisor_identifier_resolve', methods: ['GET', 'OPTIONS'])]
    public function resolve(
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
        OperationalIdentifierManager $manager,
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

        $query = (string) $request->query->get('q', '');
        $result = $manager->resolveByCodeOrPlate($query);
        if (null === $result) {
            return $this->response($request, ['message' => 'Identificador ativo ou placa nao encontrado.'], 404);
        }

        return $this->response($request, $result);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(OperationalIdentifier $id, OperationalIdentifierManager $manager): array
    {
        return [
            'id' => $id->getId(),
            'code' => $id->getCode(),
            'type' => $id->getType(),
            'subjectType' => $id->getSubjectType(),
            'vehicleId' => $id->getVehicle()?->getId(),
            'driverId' => $id->getDriver()?->getId(),
            'label' => $id->getLabel(),
            'isActive' => $id->isUsable(),
            'qrPayload' => $manager->buildQrPayload($id),
            'issuedAt' => $id->getIssuedAt()->format(\DATE_ATOM),
            'issuedBy' => $id->getIssuedBy(),
            'revokedAt' => $id->getRevokedAt()?->format(\DATE_ATOM),
            'revokedBy' => $id->getRevokedBy(),
            'revocationReason' => $id->getRevocationReason(),
        ];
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
        return \in_array($request->headers->get('Origin'), [$this->supervisorPwaOrigin, $this->managerPwaOrigin], true);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function response(Request $request, array $payload, int $status = 200): JsonResponse
    {
        $response = $this->json($payload, $status);
        $response->headers->set('Cache-Control', 'no-store');

        if ($this->hasAllowedOrigin($request)) {
            $response->headers->set('Access-Control-Allow-Origin', (string) $request->headers->get('Origin'));
            $response->headers->set('Access-Control-Allow-Methods', 'GET,POST,OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type,Authorization');
            $response->headers->set('Vary', 'Origin');
        }

        return $response;
    }
}
