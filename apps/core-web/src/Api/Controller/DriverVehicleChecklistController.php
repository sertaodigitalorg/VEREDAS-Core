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
use App\Entity\Operations\DriverVehicleChecklist;
use App\Entity\Operations\Vehicle;
use App\Service\DriverSessionAuthenticator;
use App\Service\OperationalDriverSessionManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/driver/checklists')]
final class DriverVehicleChecklistController extends AbstractController
{
    private const array PHOTO_FIELDS = [
        'trunk' => 'porta-malas',
        'hood' => 'capo',
        'rightSide' => 'lateral-direita',
        'leftSide' => 'lateral-esquerda',
        'front' => 'frente',
        'odometer' => 'odometro',
    ];

    private const array PHOTO_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private const int MAX_PHOTO_BYTES = 8_388_608;

    public function __construct(
        private readonly string $motoristaPwaOrigin,
        private readonly string $driverChecklistUploadDir,
        #[Autowire(env: 'APP_OPERATION_TIMEZONE')]
        private readonly string $operationTimezone,
    ) {
    }

    #[Route('/current', name: 'api_driver_checklist_current', methods: ['GET', 'OPTIONS'])]
    public function current(
        Request $request,
        EntityManagerInterface $entityManager,
        DriverSessionAuthenticator $authenticator,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        $session = $authenticator->findValidSession($request, $entityManager);
        $driver = $session?->getDriver();
        if (!$driver instanceof Driver) {
            return $this->response($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }

        $checklist = $entityManager->getRepository(DriverVehicleChecklist::class)->findOneBy(
            ['driver' => $driver, 'returnedAt' => null],
            ['departureAt' => 'DESC'],
        );

        return $this->response($request, [
            'checklist' => $checklist instanceof DriverVehicleChecklist
                ? $this->openChecklistPayload($checklist)
                : null,
        ]);
    }

    #[Route('/departure', name: 'api_driver_checklist_departure', methods: ['POST', 'OPTIONS'])]
    public function departure(
        Request $request,
        EntityManagerInterface $entityManager,
        DriverSessionAuthenticator $authenticator,
        OperationalDriverSessionManager $operationalSessions,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        $session = $authenticator->findValidSession($request, $entityManager);
        $driver = $session?->getDriver();
        if (!$driver instanceof Driver) {
            return $this->response($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }

        $vehicle = $driver->getCurrentVehicle();
        if (!$vehicle instanceof Vehicle || !$vehicle->isActive() || 'Ativo' !== $vehicle->getOperationalStatus()) {
            return $this->response($request, ['message' => 'Selecione um veiculo ativo antes do checklist.'], 409);
        }

        $openChecklist = $entityManager->getRepository(DriverVehicleChecklist::class)->findOneBy([
            'driver' => $driver,
            'returnedAt' => null,
        ]);
        if ($openChecklist instanceof DriverVehicleChecklist) {
            return $this->response($request, ['message' => 'Existe uma saida em aberto. Conclua o checklist de retorno.'], 409);
        }

        $cnhExpiryDate = $driver->getCnhExpiryDate();
        $operationDate = Clock::get()->now()->setTimezone(new \DateTimeZone($this->operationTimezone));
        if (null === $cnhExpiryDate || $cnhExpiryDate->format('Y-m-d') < $operationDate->format('Y-m-d')) {
            return $this->response($request, ['message' => 'A CNH está vencida ou sem validade cadastrada. Atualize a habilitação antes de registrar a saída.'], 422);
        }
        if (!$driver->canDriveCategory($vehicle->getRequiredCnhCategory())) {
            return $this->response($request, ['message' => 'A categoria da CNH do motorista não é compatível com o veículo.'], 422);
        }

        $odometerKm = $this->parseOdometerKm($request);
        if (null === $odometerKm) {
            return $this->response($request, ['message' => 'Informe uma quilometragem inteira valida.'], 400);
        }

        $photoFields = ['selfie' => 'selfie do motorista'] + self::PHOTO_FIELDS;
        $photos = $this->validatedPhotos($request, $photoFields);
        if ($photos instanceof JsonResponse) {
            return $photos;
        }
        $metadata = $this->validatedPhotoMetadata($request, $photoFields);
        if ($metadata instanceof JsonResponse) {
            return $metadata;
        }

        $checklist = new DriverVehicleChecklist();
        $checklist->setDriver($driver);
        $checklist->setVehicle($vehicle);
        $checklist->setStorageKey(bin2hex(random_bytes(16)));
        $checklist->setDepartureOdometerKm($odometerKm);

        $storedPhotos = $this->storePhotos($checklist->getStorageKey(), 'departure', $photos);
        $checklist->setDeparturePhotos($storedPhotos);
        $checklist->setDeparturePhotoMetadata($metadata);

        try {
            $entityManager->wrapInTransaction(
                static function (EntityManagerInterface $manager) use ($operationalSessions, $driver, $vehicle, $checklist): void {
                    $operationalSession = $operationalSessions->open($driver, $vehicle);
                    $checklist->setOperationalSession($operationalSession);
                    $manager->persist($checklist);
                    $manager->flush();
                },
            );
        } catch (\DomainException $exception) {
            $this->removeStoredPhotos($checklist->getStorageKey(), $storedPhotos);

            return $this->response($request, ['message' => $exception->getMessage()], 422);
        } catch (\Throwable $error) {
            $this->removeStoredPhotos($checklist->getStorageKey(), $storedPhotos);
            throw $error;
        }

        return $this->response($request, [
            'message' => 'Checklist de saida registrado.',
            'checklist' => $this->openChecklistPayload($checklist),
        ], 201);
    }

    #[Route('/{checklistId}/location', name: 'api_driver_checklist_location', requirements: ['checklistId' => '[1-9][0-9]*'], methods: ['PUT', 'DELETE', 'OPTIONS'])]
    public function updateLocation(
        int $checklistId,
        Request $request,
        EntityManagerInterface $entityManager,
        DriverSessionAuthenticator $authenticator,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }
        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem nao autorizada.'], 403);
        }
        $driver = $authenticator->findValidSession($request, $entityManager)?->getDriver();
        if (null === $driver) {
            return $this->response($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }
        $position = [
            'paused' => true,
            'updatedAt' => new \DateTimeImmutable()->format(\DATE_ATOM),
        ];
        if (!$request->isMethod('DELETE')) {
            $location = json_decode($request->getContent(), true);
            $heading = $location['heading'] ?? null;
            if (!\is_array($location)
                || !$this->inRange($location['latitude'] ?? null, -90, 90)
                || !$this->inRange($location['longitude'] ?? null, -180, 180)
                || !$this->inRange($location['accuracy'] ?? null, 0, 100000)
                || (null !== $heading && (!$this->inRange($heading, 0, 360) || $heading >= 360))) {
                return $this->response($request, ['message' => 'Localizacao invalida.'], 422);
            }
            $position = [
                'latitude' => $location['latitude'],
                'longitude' => $location['longitude'],
                'accuracy' => $location['accuracy'],
                'heading' => $heading,
                'updatedAt' => new \DateTimeImmutable()->format(\DATE_ATOM),
            ];
        }
        $affected = $entityManager->createQuery(
            'UPDATE '.DriverVehicleChecklist::class.' c SET c.latestLocation = :position WHERE c.id = :id AND c.driver = :driver AND c.returnedAt IS NULL',
        )->setParameter('position', $position, \Doctrine\DBAL\Types\Types::JSON)
            ->setParameter('id', $checklistId)
            ->setParameter('driver', $driver)
            ->execute();

        return $affected > 0
            ? $this->response($request, [], 204)
            : $this->response($request, ['message' => 'Retirada em aberto nao encontrada.'], 404);
    }

    #[Route('/return', name: 'api_driver_checklist_return', methods: ['POST', 'OPTIONS'])]
    public function returnVehicle(
        Request $request,
        EntityManagerInterface $entityManager,
        DriverSessionAuthenticator $authenticator,
        OperationalDriverSessionManager $operationalSessions,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        $session = $authenticator->findValidSession($request, $entityManager);
        $driver = $session?->getDriver();
        if (!$driver instanceof Driver) {
            return $this->response($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }

        $checklist = $entityManager->getRepository(DriverVehicleChecklist::class)->findOneBy([
            'driver' => $driver,
            'returnedAt' => null,
        ]);
        if (!$checklist instanceof DriverVehicleChecklist) {
            return $this->response($request, ['message' => 'Nao existe um checklist de saida em aberto.'], 409);
        }

        if ($driver->getCurrentVehicle()?->getId() !== $checklist->getVehicle()?->getId()) {
            return $this->response($request, ['message' => 'Selecione o mesmo veiculo usado na saida.'], 409);
        }

        $odometerKm = $this->parseOdometerKm($request);
        if (null === $odometerKm) {
            return $this->response($request, ['message' => 'Informe uma quilometragem inteira valida.'], 400);
        }
        if ($odometerKm < $checklist->getDepartureOdometerKm()) {
            return $this->response($request, ['message' => 'A quilometragem de retorno nao pode ser menor que a da saida.'], 422);
        }

        $photos = $this->validatedPhotos($request, self::PHOTO_FIELDS);
        if ($photos instanceof JsonResponse) {
            return $photos;
        }
        $metadata = $this->validatedPhotoMetadata($request, self::PHOTO_FIELDS);
        if ($metadata instanceof JsonResponse) {
            return $metadata;
        }

        $storedPhotos = $this->storePhotos($checklist->getStorageKey(), 'return', $photos);
        $checklist->setReturnOdometerKm($odometerKm);
        $checklist->setReturnPhotos($storedPhotos);
        $checklist->setReturnPhotoMetadata($metadata);
        $checklist->setReturnedAt(new \DateTimeImmutable());
        $driver->setCurrentVehicle(null);
        $driver->setCurrentAllocation(null);
        $driver->touch();

        try {
            $entityManager->wrapInTransaction(static function (EntityManagerInterface $manager) use ($checklist, $operationalSessions, $driver): void {
                $manager->flush();
                $manager->createQuery('UPDATE '.DriverVehicleChecklist::class.' c SET c.latestLocation = NULL WHERE c.id = :id')
                    ->setParameter('id', $checklist->getId())
                    ->execute();
                $operationalSessions->closeForDriver($driver);
            });
        } catch (\Throwable $error) {
            $this->removeStoredPhotos($checklist->getStorageKey(), $storedPhotos);
            throw $error;
        }

        return $this->response($request, [
            'message' => 'Checklist de retorno registrado.',
            'checklist' => [
                'id' => $checklist->getId(),
                'departureOdometerKm' => $checklist->getDepartureOdometerKm(),
                'returnOdometerKm' => $checklist->getReturnOdometerKm(),
                'distanceKm' => $odometerKm - $checklist->getDepartureOdometerKm(),
                'departureAt' => $checklist->getDepartureAt()->format(\DATE_ATOM),
                'returnedAt' => $checklist->getReturnedAt()->format(\DATE_ATOM),
            ],
        ]);
    }

    private function validatedPhotoMetadata(Request $request, array $photoFields): array|JsonResponse|null
    {
        if (!$request->request->has('photoMetadata')) {
            return null;
        }

        $invalid = fn () => $this->response($request, ['message' => 'Data, hora ou localização das fotos inválida.'], 422);
        $raw = $request->request->all()['photoMetadata'];
        if (!\is_string($raw) || \strlen($raw) > 8192) {
            return $invalid();
        }

        $metadata = json_decode($raw, true, 8);
        if (!\is_array($metadata) || \count($metadata) !== \count($photoFields)) {
            return $invalid();
        }

        $receivedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'))->format(\DATE_ATOM);
        $normalized = [];
        foreach (array_keys($photoFields) as $key) {
            $photo = $metadata[$key] ?? null;
            if (!\is_array($photo) || !\is_string($photo['capturedAt'] ?? null)
                || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z\z/', $photo['capturedAt'])
                || !\array_key_exists('location', $photo)
            ) {
                return $invalid();
            }

            $format = 'Y-m-d\\TH:i:s.v\\Z';
            $capturedAt = \DateTimeImmutable::createFromFormat('!'.$format, $photo['capturedAt'], new \DateTimeZone('UTC'));
            if (!$capturedAt || $capturedAt->format($format) !== $photo['capturedAt']) {
                return $invalid();
            }

            $location = $photo['location'];
            if (null !== $location) {
                if (!\is_array($location)
                    || !$this->inRange($location['latitude'] ?? null, -90, 90)
                    || !$this->inRange($location['longitude'] ?? null, -180, 180)
                    || !$this->inRange($location['accuracyMeters'] ?? null, 0, \PHP_FLOAT_MAX)
                ) {
                    return $invalid();
                }

                $location = array_intersect_key($location, array_flip(['latitude', 'longitude', 'accuracyMeters']));
            }

            $normalized[$key] = [
                'capturedAt' => $capturedAt->format($format),
                'receivedAt' => $receivedAt,
                'location' => $location,
            ];
        }

        return $normalized;
    }

    private function inRange(mixed $value, float $min, float $max): bool
    {
        return (\is_int($value) || \is_float($value)) && $value >= $min && $value <= $max;
    }

    /**
     * @param array<string, string> $photoFields
     *
     * @return array<string, UploadedFile>|JsonResponse
     */
    private function validatedPhotos(Request $request, array $photoFields): array|JsonResponse
    {
        $photos = [];
        foreach ($photoFields as $key => $label) {
            $file = $request->files->get($key);
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                return $this->response($request, ['message' => \sprintf('Envie a foto obrigatoria: %s.', $label)], 400);
            }

            $size = $file->getSize();
            if (null === $size || $size > self::MAX_PHOTO_BYTES) {
                return $this->response($request, ['message' => \sprintf('A foto de %s deve ter no maximo 8 MB.', $label)], 413);
            }

            if (!isset(self::PHOTO_EXTENSIONS[$file->getMimeType() ?? ''])) {
                return $this->response($request, ['message' => \sprintf('A foto de %s deve ser JPG, PNG ou WebP.', $label)], 415);
            }

            $photos[$key] = $file;
        }

        return $photos;
    }

    /**
     * @param array<string, UploadedFile> $photos
     *
     * @return array<string, string>
     */
    private function storePhotos(string $storageKey, string $stage, array $photos): array
    {
        $directory = $this->storageDirectory($storageKey);
        if (!is_dir($directory) && !mkdir($directory, 0o700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Nao foi possivel preparar o armazenamento privado das fotos.');
        }

        $storedPhotos = [];
        try {
            foreach ($photos as $key => $photo) {
                $extension = self::PHOTO_EXTENSIONS[$photo->getMimeType() ?? ''];
                $filename = \sprintf('%s-%s.%s', $stage, $key, $extension);
                $photo->move($directory, $filename);
                $storedPhotos[$key] = $filename;
            }
        } catch (\Throwable $error) {
            $this->removeStoredPhotos($storageKey, $storedPhotos);
            throw $error;
        }

        return $storedPhotos;
    }

    /**
     * @param array<string, string> $photos
     */
    private function removeStoredPhotos(string $storageKey, array $photos): void
    {
        $directory = $this->storageDirectory($storageKey);
        foreach ($photos as $filename) {
            $path = $directory.\DIRECTORY_SEPARATOR.$filename;
            if (is_file($path) && !unlink($path)) {
                throw new \RuntimeException('Nao foi possivel remover um arquivo temporario do checklist.');
            }
        }

        if (is_dir($directory)) {
            $remainingFiles = array_diff(scandir($directory) ?: [], ['.', '..']);
            if ([] === $remainingFiles && !rmdir($directory)) {
                throw new \RuntimeException('Nao foi possivel remover a pasta temporaria do checklist.');
            }
        }
    }

    private function storageDirectory(string $storageKey): string
    {
        return rtrim($this->driverChecklistUploadDir, \DIRECTORY_SEPARATOR)
            .\DIRECTORY_SEPARATOR
            .$storageKey;
    }

    private function parseOdometerKm(Request $request): ?int
    {
        $value = filter_var($request->request->get('odometerKm'), \FILTER_VALIDATE_INT);

        return false !== $value && $value >= 0 && $value <= 9_999_999 ? $value : null;
    }

    /**
     * @return array<string, int|string|null>
     */
    private function openChecklistPayload(DriverVehicleChecklist $checklist): array
    {
        $vehicle = $checklist->getVehicle();

        return [
            'id' => $checklist->getId() ?? 0,
            'vehicleId' => $vehicle?->getId() ?? 0,
            'vehiclePlate' => $vehicle?->getPlate() ?? '',
            'departureOdometerKm' => $checklist->getDepartureOdometerKm(),
            'departureAt' => $checklist->getDepartureAt()->format(\DATE_ATOM),
            'operationalSessionId' => $checklist->getOperationalSession()?->getId(),
            'operationalOccurrence' => $checklist->getOperationalSession()?->getOccurrence(),
            'organizationId' => $checklist->getOperationalSession()?->getOrganization()->getId(),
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
        return $request->headers->get('Origin') === $this->motoristaPwaOrigin;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function response(Request $request, array $payload, int $status = 200): JsonResponse
    {
        $response = $this->json($payload, $status);
        $response->headers->set('Cache-Control', 'no-store');

        if ($this->hasAllowedOrigin($request)) {
            $response->headers->set('Access-Control-Allow-Origin', $this->motoristaPwaOrigin);
            $response->headers->set('Access-Control-Allow-Methods', 'GET,POST,PUT,DELETE,OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type,Authorization');
            $response->headers->set('Vary', 'Origin');
        }

        return $response;
    }
}
