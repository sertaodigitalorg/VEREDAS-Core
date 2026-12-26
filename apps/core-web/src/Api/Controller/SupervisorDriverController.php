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
use App\Entity\Operations\Supervisor;
use App\Entity\Operations\SupervisorRegistrationRequest;
use App\Entity\Operations\SupervisorSession;
use App\Entity\Operations\TransportOperator;
use App\Entity\User;
use App\Repository\OrganizationRepository;
use App\Service\AuthorizationGrantManager;
use App\Service\DriverOrganizationManager;
use App\Service\SupervisorSessionAuthenticator;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/supervisor/drivers')]
final class SupervisorDriverController extends ApiController
{
    public function __construct(
        private readonly string $supervisorPwaOrigin,
        private readonly string $managerPwaOrigin,
        private readonly string $driverChecklistUploadDir,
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

        $session = $authenticator->findValidSession($request, $entityManager);
        if (null === $session) {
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

        $checklists = $entityManager->getRepository(DriverVehicleChecklist::class)->createQueryBuilder('checklist')
            ->select('IDENTITY(checklist.driver) AS driverId', 'vehicle.plate', 'checklist.departureAt', 'checklist.returnedAt', 'IDENTITY(vehicle.operator) AS operatorId', 'checklist.latestLocation')
            ->innerJoin('checklist.vehicle', 'vehicle')
            ->andWhere('NOT EXISTS (SELECT newer.id FROM '.DriverVehicleChecklist::class.' newer WHERE newer.driver = checklist.driver AND newer.id > checklist.id)')
            ->getQuery()
            ->getArrayResult();
        $latestChecklists = [];
        $gpsAlerts = [];
        $operatorId = $this->activeOperator($entityManager, $session)?->getId();
        foreach ($checklists as $checklist) {
            $latestChecklists[$checklist['driverId']] = [
                'plate' => $checklist['plate'],
                'departureAt' => $checklist['departureAt']->format(\DATE_ATOM),
                'returnedAt' => $checklist['returnedAt']?->format(\DATE_ATOM),
            ];
            if (null !== $operatorId && (int) $checklist['operatorId'] === $operatorId && null === $checklist['returnedAt']) {
                $gpsAlerts[$checklist['driverId']] = $this->gpsAlert($checklist['latestLocation']);
            }
        }

        return $this->response($request, [
            'drivers' => array_map(static fn (Driver $driver): array => [
                'id' => $driver->getId(),
                'fullName' => $driver->getFullName(),
                'username' => $driver->getUsername() ?? '',
                'status' => $driver->getStatus(),
                'isOnline' => isset($onlineDriverIds[$driver->getId()]),
                'latestChecklist' => $latestChecklists[$driver->getId()] ?? null,
                'gpsAlert' => $gpsAlerts[$driver->getId()] ?? null,
                'currentVehicle' => null !== $driver->getCurrentVehicle() ? [
                    'id' => $driver->getCurrentVehicle()->getId(),
                    'plate' => $driver->getCurrentVehicle()->getPlate(),
                    'prefix' => $driver->getCurrentVehicle()->getPrefix(),
                    'model' => $driver->getCurrentVehicle()->getModel(),
                ] : null,
            ], $drivers),
        ]);
    }

    #[Route('/{driverId}/location', name: 'api_supervisor_driver_location', requirements: ['driverId' => '[1-9][0-9]*'], methods: ['GET', 'OPTIONS'])]
    public function location(
        int $driverId,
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
        $operator = $this->activeOperator($entityManager, $session);
        if (null === $operator) {
            return $this->response($request, ['message' => 'O supervisor precisa estar vinculado a um operador para acessar o GPS.'], 403);
        }
        $checklist = $entityManager->getRepository(DriverVehicleChecklist::class)->createQueryBuilder('checklist')
            ->innerJoin('checklist.vehicle', 'vehicle')
            ->andWhere('IDENTITY(checklist.driver) = :driverId AND checklist.returnedAt IS NULL AND vehicle.operator = :operator')
            ->setParameter('driverId', $driverId)
            ->setParameter('operator', $operator)
            ->orderBy('checklist.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
        $location = $checklist?->getLatestLocation();
        $alert = $this->gpsAlert($location);
        if (null === $location || 'paused' === $alert) {
            return $this->response($request, ['location' => null, 'alert' => $alert]);
        }

        return $this->response($request, ['location' => $location + [
            'plate' => $checklist->getVehicle()->getPlate(),
            'stale' => 'stale' === $alert,
        ], 'alert' => $alert]);
    }

    private function activeOperator(EntityManagerInterface $entityManager, SupervisorSession $session): ?TransportOperator
    {
        $profile = $entityManager->getRepository(Supervisor::class)->findOneBy(['user' => $session->getSupervisor()]);

        return $profile?->isActive() && 'Ativo' === $profile->getStatus() ? $profile->getOperator() : null;
    }

    private function gpsAlert(?array $location): ?string
    {
        if (null === $location) {
            return null;
        }
        if ($location['paused'] ?? false) {
            return 'paused';
        }

        return new \DateTimeImmutable($location['updatedAt']) < new \DateTimeImmutable('-90 seconds') ? 'stale' : null;
    }

    #[Route('/{driverId}/checklists', name: 'api_supervisor_driver_checklists', requirements: ['driverId' => '[1-9][0-9]*'], methods: ['GET', 'OPTIONS'])]
    public function checklists(
        int $driverId,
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
        if (null === $entityManager->find(Driver::class, $driverId)) {
            return $this->response($request, ['message' => 'Motorista nao encontrado.'], 404);
        }

        $before = $request->query->getInt('before', 0);
        $pageSize = 20;
        $query = $entityManager->getRepository(DriverVehicleChecklist::class)->createQueryBuilder('checklist')
            ->select('checklist.id', 'vehicle.plate', 'vehicle.model', 'checklist.departureAt', 'checklist.departureOdometerKm', 'checklist.returnedAt', 'checklist.returnOdometerKm', 'checklist.departurePhotos', 'checklist.returnPhotos')
            ->innerJoin('checklist.vehicle', 'vehicle')
            ->andWhere('IDENTITY(checklist.driver) = :driverId')
            ->setParameter('driverId', $driverId)
            ->orderBy('checklist.id', 'DESC')
            ->setMaxResults($pageSize + 1);
        if ($before > 0) {
            $query->andWhere('checklist.id < :before')->setParameter('before', $before);
        }

        $rows = $query->getQuery()->getArrayResult();
        $checklists = \array_slice($rows, 0, $pageSize);

        return $this->response($request, [
            'totalPickups' => $entityManager->getRepository(DriverVehicleChecklist::class)->count(['driver' => $driverId]),
            'checklists' => array_map(static function (array $checklist): array {
                $checklist['departureAt'] = $checklist['departureAt']->format(\DATE_ATOM);
                $checklist['returnedAt'] = $checklist['returnedAt']?->format(\DATE_ATOM);
                $checklist['departurePhotos'] = array_keys($checklist['departurePhotos']);
                $checklist['returnPhotos'] = array_keys($checklist['returnPhotos'] ?? []);

                return $checklist;
            }, $checklists),
            'nextBefore' => \count($rows) > $pageSize ? $checklists[$pageSize - 1]['id'] : null,
        ]);
    }

    #[Route('/{driverId}/checklists/{checklistId}/photos/{stage}/{photo}', name: 'api_supervisor_driver_checklist_photo', requirements: ['driverId' => '[1-9][0-9]*', 'checklistId' => '[1-9][0-9]*', 'stage' => 'departure|return', 'photo' => '[a-zA-Z]+'], methods: ['GET', 'OPTIONS'])]
    public function checklistPhoto(
        int $driverId,
        int $checklistId,
        string $stage,
        string $photo,
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
    ): Response {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }
        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem nao autorizada.'], 403);
        }
        if (null === $authenticator->findValidSession($request, $entityManager)) {
            return $this->response($request, ['message' => 'Sessao de supervisor invalida ou expirada.'], 401);
        }

        $checklist = $entityManager->getRepository(DriverVehicleChecklist::class)->findOneBy(['id' => $checklistId, 'driver' => $driverId]);
        $photos = 'departure' === $stage ? $checklist?->getDeparturePhotos() : $checklist?->getReturnPhotos();
        $filename = $photos[$photo] ?? '';
        $storageKey = $checklist?->getStorageKey() ?? '';
        if (!preg_match('/\A[a-f0-9]{32}\z/', $storageKey)
            || !preg_match('/\A'.preg_quote($stage.'-'.$photo, '/').'\.(jpg|png|webp)\z/', $filename, $matches)) {
            return $this->response($request, ['message' => 'Foto nao encontrada.'], 404);
        }

        $path = rtrim($this->driverChecklistUploadDir, \DIRECTORY_SEPARATOR).\DIRECTORY_SEPARATOR.$storageKey.\DIRECTORY_SEPARATOR.$filename;
        if (!is_file($path) || !is_readable($path)) {
            return $this->response($request, ['message' => 'Foto nao encontrada.'], 404);
        }

        $mime = 'jpg' === $matches[1] ? 'image/jpeg' : 'image/'.$matches[1];

        return $this->applyResponseHeaders($request, new BinaryFileResponse($path, headers: [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ], public: false));
    }

    #[Route('', name: 'api_supervisor_driver_create', methods: ['POST', 'OPTIONS'])]
    #[Route('/{driverId}', name: 'api_supervisor_driver_edit', requirements: ['driverId' => '[1-9][0-9]*'], methods: ['GET', 'PUT', 'POST', 'OPTIONS'])]
    public function manage(
        Request $request,
        EntityManagerInterface $entityManager,
        SupervisorSessionAuthenticator $authenticator,
        AuthorizationGrantManager $grants,
        DriverOrganizationManager $driverOrganizations,
        OrganizationRepository $organizations,
        UserPasswordHasherInterface $passwordHasher,
        ?int $driverId = null,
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
        $actor = $session->getSupervisor();
        if (null === $actor) {
            return $this->response($request, ['message' => 'Sessao de supervisor invalida ou expirada.'], 401);
        }

        $drivers = $entityManager->getRepository(Driver::class);
        $editing = null !== $driverId;
        $driver = $editing ? $drivers->find($driverId) : new Driver();
        if (!$driver instanceof Driver) {
            return $this->response($request, ['message' => 'Motorista não encontrado.'], 404);
        }

        if ($request->isMethod('GET')) {
            return $this->response($request, ['driver' => [
                'fullName' => $driver->getFullName(),
                'cpf' => $driver->getCpf(),
                'cnh' => $driver->getCnh(),
                'cnhExpiryDate' => $driver->getCnhExpiryDate()?->format('Y-m-d') ?? '',
                'cnhCategory' => $driver->getCnhCategory() ?? '',
                'organizationId' => $driver->getOrganization()?->getId(),
                'module' => $driver->getAdministrativeModule(),
                'username' => $driver->getUsername() ?? '',
                'operator' => $driver->getOperator() ?? '',
            ]]);
        }

        $isUpload = $request->request->has('driver');
        $payload = json_decode($isUpload ? $request->request->getString('driver') : $request->getContent(), true);
        $password = \is_array($payload) && $editing && !\array_key_exists('password', $payload)
            ? ''
            : ($payload['password'] ?? null);
        if (!\is_array($payload)
            || !\is_string($payload['fullName'] ?? null)
            || !\is_string($payload['cpf'] ?? null)
            || !\is_string($payload['cnh'] ?? null)
            || !\is_string($payload['cnhExpiryDate'] ?? null)
            || !\is_string($payload['cnhCategory'] ?? null)
            || !\is_int($payload['organizationId'] ?? null)
            || !\is_string($payload['module'] ?? null)
            || !\is_string($payload['username'] ?? null)
            || !\is_string($password)
        ) {
            return $this->response($request, ['message' => 'Preencha os dados obrigatorios do motorista.'], 400);
        }

        $fullName = trim($payload['fullName']);
        $cpf = preg_replace('/\D+/', '', $payload['cpf']) ?? '';
        $cnh = trim($payload['cnh']);
        $cnhExpiryDate = trim($payload['cnhExpiryDate']);
        $cnhCategory = strtoupper(trim($payload['cnhCategory']));
        $organizationId = $payload['organizationId'];
        $module = mb_strtolower(trim($payload['module']));
        $username = mb_strtolower(trim($payload['username']));
        $keepsLegacyUsername = $editing && '' === $username && null === $driver->getUsername();
        $changesPassword = !$editing || '' !== $password;
        $operator = \is_string($payload['operator'] ?? null) ? trim($payload['operator']) : '';

        if (mb_strlen($fullName) < 3
            || mb_strlen($fullName) > 255
            || 11 !== \strlen($cpf)
            || '' === $cnh
            || mb_strlen($cnh) > 30
            || !preg_match('/^(A|B|AB|AC|AD|AE|C|D|E)$/', $cnhCategory)
            || !$this->isDate($cnhExpiryDate)
            || !\in_array($module, ['education', 'health'], true)
            || (!$keepsLegacyUsername && mb_strlen($username) < 3)
            || mb_strlen($username) > 80
            || ($changesPassword && (mb_strlen($password) < 8 || \strlen($password) > 72 || str_contains($password, "\0")))
            || mb_strlen($operator) > 255
        ) {
            return $this->response($request, ['message' => 'Confira os dados do motorista e use uma senha com pelo menos 8 caracteres.'], 422);
        }

        $organization = $organizations->find($organizationId);
        if (null === $organization || !$organization->isActive()) {
            return $this->response($request, ['message' => 'Organização inexistente ou inativa.'], 422);
        }
        if (!$editing && !$grants->isGranted($actor, $organization, 'driver_create', $module, 'driver')) {
            return $this->response($request, ['message' => 'Cadastro não autorizado nesta organização e módulo.'], 403);
        }

        foreach (['username' => $username, 'cpf' => $cpf, 'cnh' => $cnh] as $field => $value) {
            if ('' !== $value && null !== ($existing = $drivers->findOneBy([$field => $value])) && $existing !== $driver) {
                return $this->response($request, ['message' => 'Ja existe um motorista com esse usuario, CPF ou CNH.'], 409);
            }
        }

        $profilePhoto = null;
        $photo = $request->files->get('profilePhoto');
        if (null !== $photo) {
            if (!$photo instanceof UploadedFile || !$photo->isValid() || $photo->getSize() > 2 * 1024 * 1024) {
                return $this->response($request, ['message' => 'Envie uma foto de perfil de até 2 MB.'], 422);
            }
            $contents = $photo->getContent();
            $dimensions = @getimagesizefromstring($contents);
            $mimeType = $dimensions['mime'] ?? null;
            if (!\in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)
                || $dimensions[0] > 4096 || $dimensions[1] > 4096
            ) {
                return $this->response($request, ['message' => 'Envie uma foto JPG, PNG ou WebP de até 4096 × 4096 pixels.'], 422);
            }
            $profilePhoto = $editing
                ? $entityManager->getRepository(DriverProfilePhoto::class)->findOneBy(['driver' => $driver])
                : null;
            $profilePhoto ??= new DriverProfilePhoto($driver);
            $profilePhoto->replace($mimeType, $contents);
        }

        $driver->setUsername($keepsLegacyUsername ? null : $username);
        $driver->setFullName($fullName);
        $driver->setCpf($cpf);
        $driver->setCnh($cnh);
        $driver->setCnhExpiryDate(new \DateTimeImmutable($cnhExpiryDate));
        $driver->setCnhCategory($cnhCategory);
        $driver->setAdministrativeModule($module);
        $driver->setOperator($operator);
        if (!$editing) {
            $driver->setStatus('Pendente');
        }
        if ($changesPassword) {
            $driver->setPasswordHash($passwordHasher->hashPassword($driver, $password));
        }
        $driver->touch();

        try {
            $entityManager->wrapInTransaction(static function () use ($entityManager, $driver, $editing, $changesPassword, $profilePhoto, $organization, $actor, $driverOrganizations): void {
                $entityManager->persist($driver);
                if (null !== $profilePhoto) {
                    $entityManager->persist($profilePhoto);
                }
                $entityManager->flush();
                $driverOrganizations->assign($driver, $organization, $actor);
                $entityManager->flush();
                if ($editing && $changesPassword) {
                    $entityManager->createQuery('DELETE FROM '.DriverSession::class.' session WHERE session.driver = :driver')
                        ->setParameter('driver', $driver)
                        ->execute();
                }
            });
        } catch (UniqueConstraintViolationException) {
            return $this->response($request, ['message' => 'Ja existe um motorista com esses dados.'], 409);
        }

        return $this->response($request, [
            'message' => $editing ? 'Motorista atualizado com sucesso.' : 'Cadastro enviado para aprovação do gestor.',
            'driver' => [
                'id' => $driver->getId(),
                'fullName' => $driver->getFullName(),
                'username' => $driver->getUsername() ?? '',
                'organizationId' => $driver->getOrganization()?->getId(),
                'module' => $driver->getAdministrativeModule(),
                'cnhCategory' => $driver->getCnhCategory(),
            ],
        ], $editing ? 200 : 201);
    }

    #[Route('/management', name: 'api_manager_people', methods: ['GET', 'OPTIONS'])]
    public function management(Request $request, EntityManagerInterface $manager, SupervisorSessionAuthenticator $authenticator): JsonResponse
    {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }
        if (null === $this->managementUser($request, $manager, $authenticator)) {
            return $this->response($request, ['message' => 'Acesso exclusivo de gestor.'], 403);
        }

        $invites = $manager->getRepository(SupervisorRegistrationRequest::class)->findBy([
            'managerRequest' => false,
            'status' => SupervisorRegistrationRequest::STATUS_PENDING,
        ], ['createdAt' => 'ASC']);
        $supervisors = $manager->getRepository(Supervisor::class)->findBy(['isActive' => true], ['fullName' => 'ASC']);

        return $this->response($request, [
            'invites' => array_map(static fn (SupervisorRegistrationRequest $item): array => [
                'id' => $item->getId(), 'name' => $item->getFullName(), 'username' => $item->getUsername(),
            ], $invites),
            'supervisors' => array_values(array_map(static fn (Supervisor $item): array => [
                'id' => $item->getId(), 'name' => $item->getFullName(), 'username' => $item->getUsername(),
            ], array_filter($supervisors, static fn (Supervisor $item): bool => null !== $item->getUser() && !$item->getUser()->canManageOperations()))),
        ]);
    }

    #[Route('/management/{kind}/{id}/{decision}', name: 'api_manager_people_decision', requirements: [
        'kind' => 'drivers|invites|supervisors', 'id' => '[1-9][0-9]*', 'decision' => 'approve|remove',
    ], methods: ['POST', 'OPTIONS'])]
    public function decide(
        Request $request, EntityManagerInterface $manager, SupervisorSessionAuthenticator $authenticator,
        string $kind, int $id, string $decision,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }
        $actor = $this->managementUser($request, $manager, $authenticator);
        if (null === $actor) {
            return $this->response($request, ['message' => 'Acesso exclusivo de gestor.'], 403);
        }

        try {
            $message = $manager->wrapInTransaction(static function (EntityManagerInterface $manager) use ($kind, $id, $decision, $actor): ?string {
                $lock = \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE;
                if ('drivers' === $kind) {
                    $driver = $manager->find(Driver::class, $id, $lock);
                    if (!$driver || ('approve' === $decision && 'Pendente' !== $driver->getStatus())) {
                        return 'Motorista indisponível para esta decisão.';
                    }
                    if ('remove' === $decision && $manager->getRepository(DriverVehicleChecklist::class)->count(['driver' => $driver, 'returnedAt' => null])) {
                        return 'Conclua a devolução do veículo antes de remover o motorista.';
                    }
                    $driver->setStatus('approve' === $decision ? 'Ativo' : 'Inativo');
                    if ('remove' === $decision) {
                        $driver->setCurrentVehicle(null);
                        $manager->createQuery('DELETE FROM '.DriverSession::class.' s WHERE s.driver = :driver')->setParameter('driver', $driver)->execute();
                    }

                    return null;
                }
                if ('supervisors' === $kind) {
                    $profile = $manager->find(Supervisor::class, $id, $lock);
                    $user = $profile?->getUser();
                    if ('remove' !== $decision || !$user || $user->canManageOperations() || \in_array(User::ROLE_ADMIN, $user->getRoles(), true)) {
                        return 'Supervisor indisponível para esta decisão.';
                    }
                    $profile->setIsActive(false);
                    $user->setIsActive(false);
                    $manager->createQuery('DELETE FROM '.SupervisorSession::class.' s WHERE s.supervisor = :user')->setParameter('user', $user)->execute();

                    return null;
                }

                $invite = $manager->find(SupervisorRegistrationRequest::class, $id, $lock);
                if (!$invite || $invite->isManagerRequest() || SupervisorRegistrationRequest::STATUS_PENDING !== $invite->getStatus()) {
                    return 'A solicitação não está mais pendente.';
                }
                if ('remove' === $decision) {
                    $invite->review(SupervisorRegistrationRequest::STATUS_REJECTED, $actor);

                    return null;
                }
                $users = $manager->getRepository(User::class);
                if (null === $invite->getPasswordHash()
                    || $users->findOneBy(['username' => $invite->getUsername()])
                    || $users->findOneBy(['email' => $invite->getEmail()])
                    || $manager->getRepository(Supervisor::class)->findOneBy(['cpf' => $invite->getCpf()])) {
                    return 'Os dados da solicitação já estão em uso ou a credencial não é válida.';
                }
                $user = new User();
                $user->setUsername($invite->getUsername());
                $user->setEmail($invite->getEmail());
                $user->setPassword($invite->getPasswordHash());
                $user->setRoles([User::ROLE_SUPERVISOR]);
                $profile = new Supervisor();
                $profile->setFullName($invite->getFullName());
                $profile->setCpf($invite->getCpf());
                $profile->setPhone($invite->getPhone());
                $profile->setUser($user);
                $manager->persist($user);
                $manager->persist($profile);
                $invite->review(SupervisorRegistrationRequest::STATUS_APPROVED, $actor);

                return null;
            });
        } catch (UniqueConstraintViolationException) {
            $message = 'Os dados da solicitação já estão em uso.';
        }

        return $this->response($request, ['message' => $message ?? 'Decisão registrada.'], null === $message ? 200 : 409);
    }

    private function managementUser(Request $request, EntityManagerInterface $manager, SupervisorSessionAuthenticator $authenticator): ?User
    {
        if (!$this->hasAllowedOrigin($request)) {
            return null;
        }
        $user = $authenticator->findValidSession($request, $manager)?->getSupervisor();

        return $user?->canManageOperations() ? $user : null;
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
        return \in_array($request->headers->get('Origin'), [$this->supervisorPwaOrigin, $this->managerPwaOrigin], true);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function response(Request $request, array $payload, int $status = 200): JsonResponse
    {
        $response = $this->json($payload, $status);
        $this->applyResponseHeaders($request, $response);

        return $response;
    }

    private function applyResponseHeaders(Request $request, Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');

        if ($this->hasAllowedOrigin($request)) {
            $response->headers->set('Access-Control-Allow-Origin', $request->headers->get('Origin'));
            $response->headers->set('Access-Control-Allow-Methods', 'GET,POST,PUT,OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type,Authorization');
            $response->headers->set('Vary', 'Origin');
        }

        return $response;
    }
}
