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
use App\Entity\Operations\DriverProfilePhoto;
use App\Entity\Operations\DriverSession;
use App\Entity\Operations\DriverVehicleChecklist;
use App\Entity\Operations\Vehicle;
use App\Service\DriverSessionAuthenticator;
use App\Service\OperationalDriverSessionManager;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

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
        if (!\is_array($payload)
            || !\is_string($payload['identifier'] ?? null)
            || !\is_string($payload['password'] ?? null)
            || '' === trim($payload['identifier'])
            || '' === $payload['password']
        ) {
            return $this->jsonResponse($request, ['message' => 'Informe o CPF ou nome de usuario e a senha.'], 400);
        }

        $identifier = mb_strtolower(trim($payload['identifier']));
        $cpf = preg_replace('/\D+/', '', $identifier) ?? '';
        $login = $entityManager->wrapInTransaction(static function () use ($entityManager, $passwordHasher, $identifier, $cpf, $payload): ?array {
            $driver = $entityManager->getRepository(Driver::class)->createQueryBuilder('driver')
                ->andWhere('driver.username = :username OR driver.cpf = :cpf')
                ->setParameter('username', $identifier)
                ->setParameter('cpf', $cpf)
                ->setMaxResults(1)
                ->getQuery()
                ->setLockMode(LockMode::PESSIMISTIC_READ)
                ->getOneOrNullResult();

            if (!$driver instanceof Driver
                || null === $driver->getPassword()
                || !$driver->isActive()
                || 'Ativo' !== $driver->getStatus()
                || !$passwordHasher->isPasswordValid($driver, $payload['password'])
            ) {
                return null;
            }

            $token = bin2hex(random_bytes(32));
            $expiresAt = new \DateTimeImmutable('+12 hours');
            $session = new DriverSession();
            $session->setDriver($driver);
            $session->setTokenHash(hash('sha256', $token));
            $session->setExpiresAt($expiresAt);
            $session->setLastSeenAt(new \DateTimeImmutable());
            $entityManager->persist($session);

            return [$driver, $token, $expiresAt];
        });
        if (null === $login) {
            return $this->jsonResponse($request, ['message' => 'CPF/nome de usuario ou senha incorretos.'], 401);
        }
        [$driver, $token, $expiresAt] = $login;

        $response = $this->jsonResponse($request, [
            'accessToken' => $token,
            'expiresAt' => $expiresAt->format(\DATE_ATOM),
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
    ): JsonResponse {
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

        $session->setLastSeenAt(new \DateTimeImmutable());
        $entityManager->flush();

        return $this->jsonResponse($request, [
            'expiresAt' => $session->getExpiresAt()?->format(\DATE_ATOM),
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
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        if ($request->headers->get('Origin') !== $this->motoristaPwaOrigin) {
            return $this->jsonResponse($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        $session = $authenticator->findValidSession($request, $entityManager);
        $driver = $session?->getDriver();
        if (!$driver instanceof Driver) {
            return $this->jsonResponse($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }

        $reservedVehicleRows = $entityManager->getRepository(Driver::class)->createQueryBuilder('driver')
            ->select('IDENTITY(driver.currentVehicle) AS vehicleId')
            ->andWhere('driver.currentVehicle IS NOT NULL')
            ->andWhere('driver.id != :driverId')
            ->setParameter('driverId', $driver->getId())
            ->getQuery()
            ->getScalarResult();
        $reservedVehicleIds = array_fill_keys(
            array_map('intval', array_column($reservedVehicleRows, 'vehicleId')),
            true,
        );

        $vehicles = $entityManager->getRepository(Vehicle::class)->createQueryBuilder('vehicle')
            ->orderBy('vehicle.plate', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->jsonResponse($request, [
            'vehicles' => array_map(static function (Vehicle $vehicle) use ($reservedVehicleIds, $driver): array {
                $vehicleId = $vehicle->getId() ?? 0;
                $isActive = $vehicle->isActive();
                $operationalStatus = $vehicle->getOperationalStatus();
                $compatible = $driver->canDriveCategory($vehicle->getRequiredCnhCategory());

                return [
                    'id' => $vehicleId,
                    'plate' => $vehicle->getPlate(),
                    'prefix' => $vehicle->getPrefix(),
                    'model' => $vehicle->getModel(),
                    'capacity' => $vehicle->getCapacity(),
                    'accessible' => $vehicle->isAccessible(),
                    'active' => $isActive,
                    'operationalStatus' => $operationalStatus,
                    'compatible' => $compatible,
                    'available' => $compatible && $isActive && 'Ativo' === $operationalStatus && !isset($reservedVehicleIds[$vehicleId]),
                ];
            }, $vehicles),
        ]);
    }

    #[Route('/vehicle', name: 'api_driver_vehicle_assign', methods: ['POST', 'OPTIONS'])]
    public function assignVehicle(
        Request $request,
        EntityManagerInterface $entityManager,
        DriverSessionAuthenticator $authenticator,
        OperationalDriverSessionManager $operationalSessions,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        $session = $authenticator->findValidSession($request, $entityManager);
        if (null === $session) {
            return $this->jsonResponse($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }

        $payload = json_decode($request->getContent(), true);
        $vehicleId = \is_array($payload) ? ($payload['vehicleId'] ?? null) : null;
        if (null !== $vehicleId && (!\is_int($vehicleId) || $vehicleId < 1)) {
            return $this->jsonResponse($request, ['message' => 'Informe o veiculo utilizado.'], 400);
        }

        $driver = $session->getDriver();
        if (!$driver instanceof Driver) {
            return $this->jsonResponse($request, ['message' => 'Motorista invalido.'], 401);
        }

        $assignment = $entityManager->wrapInTransaction(
            function (EntityManagerInterface $entityManager) use ($driver, $vehicleId, $operationalSessions): array {
                $lockedDriver = $entityManager->find(Driver::class, $driver->getId(), LockMode::PESSIMISTIC_WRITE);
                if (!$lockedDriver instanceof Driver) {
                    return ['error' => 'Motorista invalido.', 'status' => 401];
                }

                $openChecklist = $entityManager->getRepository(DriverVehicleChecklist::class)->findOneBy([
                    'driver' => $lockedDriver,
                    'returnedAt' => null,
                ]);
                if ($openChecklist instanceof DriverVehicleChecklist
                    && $lockedDriver->getCurrentVehicle()?->getId() !== $vehicleId
                ) {
                    return ['error' => 'Conclua o checklist de retorno antes de trocar o veiculo.', 'status' => 409];
                }

                if (null === $vehicleId) {
                    $lockedDriver->setCurrentVehicle(null);
                    $lockedDriver->setCurrentAllocation(null);
                    $lockedDriver->touch();

                    return ['message' => 'Veiculo removido da utilizacao atual.', 'vehicle' => null];
                }

                $vehicle = $entityManager->find(Vehicle::class, $vehicleId, LockMode::PESSIMISTIC_WRITE);
                if (!$vehicle instanceof Vehicle
                    || !$vehicle->isActive()
                    || 'Ativo' !== $vehicle->getOperationalStatus()
                ) {
                    return ['error' => 'Veiculo nao encontrado ou indisponivel.', 'status' => 404];
                }

                if ($this->isVehicleAssignedToAnotherDriver($entityManager, $vehicle, $lockedDriver)) {
                    return ['error' => 'Este veiculo ja esta reservado para outro motorista.', 'status' => 409];
                }
                if (!$lockedDriver->canDriveCategory($vehicle->getRequiredCnhCategory())) {
                    return ['error' => 'A categoria da CNH do motorista não é compatível com o veículo.', 'status' => 422];
                }
                try {
                    [, $allocation] = $operationalSessions->assertEligible($lockedDriver, $vehicle);
                } catch (\DomainException $exception) {
                    return ['error' => $exception->getMessage(), 'status' => 422];
                }

                $lockedDriver->setCurrentVehicle($vehicle);
                $lockedDriver->setCurrentAllocation($allocation);
                $lockedDriver->touch();

                return ['message' => 'Veiculo associado ao motorista.', 'vehicle' => $vehicle];
            },
        );

        if (isset($assignment['error'])) {
            return $this->jsonResponse($request, ['message' => $assignment['error']], $assignment['status']);
        }

        $vehicle = $assignment['vehicle'];
        if (null === $vehicle) {
            return $this->jsonResponse($request, [
                'message' => $assignment['message'],
                'vehicle' => null,
            ]);
        }

        return $this->jsonResponse($request, [
            'message' => $assignment['message'],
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

    private function isVehicleAssignedToAnotherDriver(
        EntityManagerInterface $entityManager,
        Vehicle $vehicle,
        Driver $driver,
    ): bool {
        return null !== $entityManager->getRepository(Driver::class)->createQueryBuilder('assignedDriver')
            ->select('assignedDriver.id')
            ->andWhere('assignedDriver.currentVehicle = :vehicle')
            ->andWhere('assignedDriver.id != :driverId')
            ->setParameter('vehicle', $vehicle)
            ->setParameter('driverId', $driver->getId())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    #[Route('/logout', name: 'api_driver_logout', methods: ['POST', 'OPTIONS'])]
    public function logout(
        Request $request,
        EntityManagerInterface $entityManager,
        DriverSessionAuthenticator $authenticator,
    ): JsonResponse {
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

    #[Route('/profile-photo', name: 'api_driver_profile_photo', methods: ['GET', 'OPTIONS'])]
    public function profilePhoto(
        Request $request,
        EntityManagerInterface $entityManager,
        DriverSessionAuthenticator $authenticator,
    ): Response {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }
        if ($request->headers->get('Origin') !== $this->motoristaPwaOrigin) {
            return $this->jsonResponse($request, ['message' => 'Origem nao autorizada.'], 403);
        }
        $session = $authenticator->findValidSession($request, $entityManager);
        if (null === $session) {
            return $this->jsonResponse($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }
        $photo = $entityManager->getRepository(DriverProfilePhoto::class)->findOneBy(['driver' => $session->getDriver()]);
        if (null === $photo || false === ($contents = $photo->getContents())) {
            return $this->jsonResponse($request, ['message' => 'Nenhuma foto de perfil cadastrada.'], 404);
        }

        return new Response($contents, headers: [
            'Content-Type' => $photo->getMimeType(),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Access-Control-Allow-Origin' => $this->motoristaPwaOrigin,
            'Vary' => 'Origin',
        ]);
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
