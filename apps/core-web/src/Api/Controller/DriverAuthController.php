<?php

namespace App\Api\Controller;

use App\Entity\Operations\Driver;
use App\Entity\Operations\DriverSession;
use App\Entity\Operations\DriverVehicleChecklist;
use App\Entity\Operations\Vehicle;
use App\Service\DriverSessionAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[Route('/api/v1/driver/auth')]
final class DriverAuthController extends AbstractController
{
    public function __construct(
        private readonly string $motoristaPwaOrigin,
    ) {
    }

    #[Route('/login', name: 'api_driver_login', methods: ['POST', 'OPTIONS'])]
    public function login(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)
            || !is_string($payload['identifier'] ?? null)
            || !is_string($payload['password'] ?? null)
            || '' === trim($payload['identifier'])
            || '' === $payload['password']
        ) {
            return $this->jsonResponse($request, ['message' => 'Informe o CPF ou nome de usuario e a senha.'], 400);
        }

        $identifier = mb_strtolower(trim($payload['identifier']));
        $cpf = preg_replace('/\D+/', '', $identifier) ?? '';
        $repository = $entityManager->getRepository(Driver::class);
        $driver = $repository->createQueryBuilder('driver')
            ->andWhere('driver.username = :username OR driver.cpf = :cpf')
            ->setParameter('username', $identifier)
            ->setParameter('cpf', $cpf)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$driver instanceof Driver
            || null === $driver->getPassword()
            || !$driver->isActive()
            || 'Ativo' !== $driver->getStatus()
            || !$passwordHasher->isPasswordValid($driver, $payload['password'])
        ) {
            return $this->jsonResponse($request, ['message' => 'CPF/nome de usuario ou senha incorretos.'], 401);
        }

        $token = bin2hex(random_bytes(32));
        $expiresAt = new \DateTimeImmutable('+12 hours');
        $session = new DriverSession();
        $session->setDriver($driver);
        $session->setTokenHash(hash('sha256', $token));
        $session->setExpiresAt($expiresAt);
        $entityManager->persist($session);
        $entityManager->flush();

        $response = $this->jsonResponse($request, [
            'accessToken' => $token,
            'expiresAt' => $expiresAt->format(DATE_ATOM),
            'driver' => [
                'id' => $driver->getId(),
                'fullName' => $driver->getFullName(),
                'username' => $driver->getUsername(),
                'currentVehicle' => null !== $driver->getCurrentVehicle() ? [
                    'id' => $driver->getCurrentVehicle()->getId(),
                    'plate' => $driver->getCurrentVehicle()->getPlate(),
                    'prefix' => $driver->getCurrentVehicle()->getPrefix(),
                    'model' => $driver->getCurrentVehicle()->getModel(),
                    'capacity' => $driver->getCurrentVehicle()->getCapacity(),
                    'accessible' => $driver->getCurrentVehicle()->isAccessible(),
                ] : null,
            ],
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    #[Route('/session', name: 'api_driver_session', methods: ['GET', 'OPTIONS'])]
    public function session(
        Request $request,
        EntityManagerInterface $entityManager,
        DriverSessionAuthenticator $authenticator,
    ): JsonResponse
    {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        $session = $authenticator->findValidSession($request, $entityManager);
        if (null === $session) {
            return $this->jsonResponse($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }

        $driver = $session->getDriver();
        if (null === $driver) {
            return $this->jsonResponse($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }

        return $this->jsonResponse($request, [
            'expiresAt' => $session->getExpiresAt()?->format(DATE_ATOM),
            'driver' => [
                'id' => $driver->getId(),
                'fullName' => $driver->getFullName(),
                'username' => $driver->getUsername(),
                'currentVehicle' => null !== $driver->getCurrentVehicle() ? [
                    'id' => $driver->getCurrentVehicle()->getId(),
                    'plate' => $driver->getCurrentVehicle()->getPlate(),
                    'prefix' => $driver->getCurrentVehicle()->getPrefix(),
                    'model' => $driver->getCurrentVehicle()->getModel(),
                    'capacity' => $driver->getCurrentVehicle()->getCapacity(),
                    'accessible' => $driver->getCurrentVehicle()->isAccessible(),
                ] : null,
            ],
        ]);
    }

    #[Route('/vehicles', name: 'api_driver_vehicle_list', methods: ['GET', 'OPTIONS'])]
    public function vehicles(
        Request $request,
        EntityManagerInterface $entityManager,
        DriverSessionAuthenticator $authenticator,
    ): JsonResponse
    {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        if ($request->headers->get('Origin') !== $this->motoristaPwaOrigin) {
            return $this->jsonResponse($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        if (null === $authenticator->findValidSession($request, $entityManager)) {
            return $this->jsonResponse($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }

        $vehicles = $entityManager->getRepository(Vehicle::class)->createQueryBuilder('vehicle')
            ->andWhere('vehicle.isActive = :active')
            ->andWhere('vehicle.operationalStatus = :status')
            ->setParameter('active', true)
            ->setParameter('status', 'Ativo')
            ->orderBy('vehicle.plate', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->jsonResponse($request, [
            'vehicles' => array_map(static fn (Vehicle $vehicle): array => [
                'id' => $vehicle->getId(),
                'plate' => $vehicle->getPlate(),
                'prefix' => $vehicle->getPrefix(),
                'model' => $vehicle->getModel(),
                'capacity' => $vehicle->getCapacity(),
                'accessible' => $vehicle->isAccessible(),
            ], $vehicles),
        ]);
    }

    #[Route('/vehicle', name: 'api_driver_vehicle_assign', methods: ['POST', 'OPTIONS'])]
    public function assignVehicle(
        Request $request,
        EntityManagerInterface $entityManager,
        DriverSessionAuthenticator $authenticator,
    ): JsonResponse
    {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        $session = $authenticator->findValidSession($request, $entityManager);
        if (null === $session) {
            return $this->jsonResponse($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }

        $payload = json_decode($request->getContent(), true);
        $vehicleId = is_array($payload) ? ($payload['vehicleId'] ?? null) : null;
        if (null === $vehicleId) {
            $driver = $session->getDriver();
            if (!$driver instanceof Driver) {
                return $this->jsonResponse($request, ['message' => 'Motorista invalido.'], 401);
            }
            $openChecklist = $entityManager->getRepository(DriverVehicleChecklist::class)->findOneBy([
                'driver' => $driver,
                'returnedAt' => null,
            ]);
            if ($openChecklist instanceof DriverVehicleChecklist) {
                return $this->jsonResponse($request, ['message' => 'Conclua o checklist de retorno antes de trocar o veiculo.'], 409);
            }
            $driver->setCurrentVehicle(null);
            $driver->touch();
            $entityManager->flush();
            return $this->jsonResponse($request, ['message' => 'Veiculo removido da utilizacao atual.', 'vehicle' => null]);
        }

        if (!is_int($vehicleId) || $vehicleId < 1) {
            return $this->jsonResponse($request, ['message' => 'Informe o veiculo utilizado.'], 400);
        }

        $vehicle = $entityManager->find(Vehicle::class, $vehicleId);
        if (!$vehicle instanceof Vehicle
            || !$vehicle->isActive()
            || 'Ativo' !== $vehicle->getOperationalStatus()
        ) {
            return $this->jsonResponse($request, ['message' => 'Veiculo nao encontrado ou indisponivel.'], 404);
        }

        $driver = $session->getDriver();
        if (!$driver instanceof Driver) {
            return $this->jsonResponse($request, ['message' => 'Motorista invalido.'], 401);
        }
        $openChecklist = $entityManager->getRepository(DriverVehicleChecklist::class)->findOneBy([
            'driver' => $driver,
            'returnedAt' => null,
        ]);
        if ($openChecklist instanceof DriverVehicleChecklist
            && $driver->getCurrentVehicle()?->getId() !== $vehicleId
        ) {
            return $this->jsonResponse($request, ['message' => 'Conclua o checklist de retorno antes de trocar o veiculo.'], 409);
        }

        $driver->setCurrentVehicle($vehicle);
        $driver->touch();
        $entityManager->flush();

        return $this->jsonResponse($request, [
            'message' => 'Veiculo associado ao motorista.',
            'vehicle' => [
                'id' => $vehicle->getId(),
                'plate' => $vehicle->getPlate(),
                'prefix' => $vehicle->getPrefix(),
                'model' => $vehicle->getModel(),
                'capacity' => $vehicle->getCapacity(),
                'accessible' => $vehicle->isAccessible(),
            ],
        ]);
    }

    #[Route('/logout', name: 'api_driver_logout', methods: ['POST', 'OPTIONS'])]
    public function logout(
        Request $request,
        EntityManagerInterface $entityManager,
        DriverSessionAuthenticator $authenticator,
    ): JsonResponse
    {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        $session = $authenticator->findValidSession($request, $entityManager);
        if (null === $session) {
            return $this->jsonResponse($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }

        $entityManager->remove($session);
        $entityManager->flush();

        return $this->jsonResponse($request, ['ok' => true]);
    }

    private function preflight(Request $request): JsonResponse
    {
        if ($request->headers->get('Origin') !== $this->motoristaPwaOrigin) {
            return $this->jsonResponse($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        return $this->jsonResponse($request, [], 204);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function jsonResponse(Request $request, array $payload, int $status = 200): JsonResponse
    {
        $response = $this->json($payload, $status);
        $response->headers->set('Cache-Control', 'no-store');

        if ($request->headers->get('Origin') === $this->motoristaPwaOrigin) {
            $response->headers->set('Access-Control-Allow-Origin', $this->motoristaPwaOrigin);
            $response->headers->set('Access-Control-Allow-Methods', 'GET,POST,OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type,Authorization');
            $response->headers->set('Vary', 'Origin');
        }

        return $response;
    }
}
