<?php

namespace App\Api\Controller;

use App\Entity\Operations\Driver;
use App\Entity\Operations\DriverSession;
use App\Service\SupervisorSessionAuthenticator;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/supervisor/drivers')]
final class SupervisorDriverController extends ApiController
{
    public function __construct(
        private readonly string $supervisorPwaOrigin,
    ) {
    }

    #[Route('', name: 'api_supervisor_driver_list', methods: ['GET'])]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
    ): JsonResponse {
        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        if (null === $authenticator->findValidSession($request, $entityManager)) {
            return $this->response($request, ['message' => 'Sessao de supervisor invalida ou expirada.'], 401);
        }

        $drivers = $entityManager->getRepository(Driver::class)->createQueryBuilder('driver')
            ->orderBy('driver.fullName', 'ASC')
            ->getQuery()
            ->getResult();
        $now = new \DateTimeImmutable();
        $onlineDriverRows = $entityManager->getRepository(DriverSession::class)->createQueryBuilder('session')
            ->select('IDENTITY(session.driver) AS driverId')
            ->innerJoin('session.driver', 'driver')
            ->andWhere('driver.isActive = :driverActive')
            ->andWhere('driver.status = :driverStatus')
            ->andWhere('session.expiresAt > :now')
            ->andWhere('session.lastSeenAt >= :recentActivity')
            ->setParameter('driverActive', true)
            ->setParameter('driverStatus', 'Ativo')
            ->setParameter('now', $now)
            ->setParameter('recentActivity', $now->modify('-2 minutes'))
            ->getQuery()
            ->getScalarResult();
        $onlineDriverIds = array_fill_keys(array_map(
            static fn (array $row): int => (int) $row['driverId'],
            $onlineDriverRows,
        ), true);

        return $this->response($request, [
            'drivers' => array_map(static fn (Driver $driver): array => [
                'id' => $driver->getId(),
                'fullName' => $driver->getFullName(),
                'username' => $driver->getUsername() ?? '',
                'status' => $driver->getStatus(),
                'isOnline' => isset($onlineDriverIds[$driver->getId()]),
                'currentVehicle' => null !== $driver->getCurrentVehicle() ? [
                    'id' => $driver->getCurrentVehicle()->getId(),
                    'plate' => $driver->getCurrentVehicle()->getPlate(),
                    'prefix' => $driver->getCurrentVehicle()->getPrefix(),
                    'model' => $driver->getCurrentVehicle()->getModel(),
                ] : null,
            ], $drivers),
        ]);
    }

    #[Route('', name: 'api_supervisor_driver_create', methods: ['POST', 'OPTIONS'])]
    public function create(
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
        UserPasswordHasherInterface $passwordHasher,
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

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)
            || !is_string($payload['fullName'] ?? null)
            || !is_string($payload['cpf'] ?? null)
            || !is_string($payload['cnh'] ?? null)
            || !is_string($payload['cnhExpiryDate'] ?? null)
            || !is_string($payload['username'] ?? null)
            || !is_string($payload['password'] ?? null)
        ) {
            return $this->response($request, ['message' => 'Preencha os dados obrigatorios do motorista.'], 400);
        }

        $fullName = trim($payload['fullName']);
        $cpf = preg_replace('/\D+/', '', $payload['cpf']) ?? '';
        $cnh = trim($payload['cnh']);
        $cnhExpiryDate = trim($payload['cnhExpiryDate']);
        $username = mb_strtolower(trim($payload['username']));
        $password = $payload['password'];
        $operator = is_string($payload['operator'] ?? null) ? trim($payload['operator']) : '';

        if (mb_strlen($fullName) < 3
            || mb_strlen($fullName) > 255
            || 11 !== strlen($cpf)
            || '' === $cnh
            || mb_strlen($cnh) > 30
            || !$this->isDate($cnhExpiryDate)
            || mb_strlen($username) < 3
            || mb_strlen($username) > 80
            || mb_strlen($password) < 8
            || mb_strlen($operator) > 255
        ) {
            return $this->response($request, ['message' => 'Confira os dados do motorista e use uma senha com pelo menos 8 caracteres.'], 422);
        }

        $drivers = $entityManager->getRepository(Driver::class);
        if (null !== $drivers->findOneBy(['username' => $username])
            || null !== $drivers->findOneBy(['cpf' => $cpf])
            || null !== $drivers->findOneBy(['cnh' => $cnh])
        ) {
            return $this->response($request, ['message' => 'Ja existe um motorista com esse usuario, CPF ou CNH.'], 409);
        }

        $driver = new Driver();
        $driver->setUsername($username);
        $driver->setFullName($fullName);
        $driver->setCpf($cpf);
        $driver->setCnh($cnh);
        $driver->setCnhExpiryDate(new \DateTimeImmutable($cnhExpiryDate));
        $driver->setOperator($operator);
        $driver->setStatus('Ativo');
        $driver->setPasswordHash($passwordHasher->hashPassword($driver, $password));

        $entityManager->persist($driver);
        try {
            $entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->response($request, ['message' => 'Ja existe um motorista com esses dados.'], 409);
        }

        return $this->response($request, [
            'message' => 'Motorista cadastrado com sucesso.',
            'driver' => [
                'id' => $driver->getId(),
                'fullName' => $driver->getFullName(),
                'username' => $driver->getUsername(),
            ],
        ], 201);
    }

    private function isDate(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $value;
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
        return $request->headers->get('Origin') === $this->supervisorPwaOrigin;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function response(Request $request, array $payload, int $status = 200): JsonResponse
    {
        $response = $this->json($payload, $status);
        $response->headers->set('Cache-Control', 'no-store');

        if ($this->hasAllowedOrigin($request)) {
            $response->headers->set('Access-Control-Allow-Origin', $this->supervisorPwaOrigin);
            $response->headers->set('Access-Control-Allow-Methods', 'GET,POST,OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type,Authorization');
            $response->headers->set('Vary', 'Origin');
        }

        return $response;
    }
}
