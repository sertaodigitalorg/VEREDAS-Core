<?php

namespace App\Api\Controller;

use App\Entity\Operations\Driver;
use App\Entity\Operations\DriverSession;
use App\Entity\Operations\DriverVehicleChecklist;
use App\Entity\Operations\Vehicle;
use App\Service\DriverSessionAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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

        $odometerKm = $this->parseOdometerKm($request);
        if (null === $odometerKm) {
            return $this->response($request, ['message' => 'Informe uma quilometragem inteira valida.'], 400);
        }

        $photos = $this->validatedPhotos($request);
        if ($photos instanceof JsonResponse) {
            return $photos;
        }

        $checklist = new DriverVehicleChecklist();
        $checklist->setDriver($driver);
        $checklist->setVehicle($vehicle);
        $checklist->setStorageKey(bin2hex(random_bytes(16)));
        $checklist->setDepartureOdometerKm($odometerKm);

        $storedPhotos = $this->storePhotos($checklist->getStorageKey(), 'departure', $photos);
        $checklist->setDeparturePhotos($storedPhotos);

        $entityManager->persist($checklist);
        try {
            $entityManager->flush();
        } catch (\Throwable $error) {
            $this->removeStoredPhotos($checklist->getStorageKey(), $storedPhotos);
            throw $error;
        }

        return $this->response($request, [
            'message' => 'Checklist de saida registrado.',
            'checklist' => $this->openChecklistPayload($checklist),
        ], 201);
    }

    #[Route('/return', name: 'api_driver_checklist_return', methods: ['POST', 'OPTIONS'])]
    public function returnVehicle(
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

        $photos = $this->validatedPhotos($request);
        if ($photos instanceof JsonResponse) {
            return $photos;
        }

        $storedPhotos = $this->storePhotos($checklist->getStorageKey(), 'return', $photos);
        $checklist->setReturnOdometerKm($odometerKm);
        $checklist->setReturnPhotos($storedPhotos);
        $checklist->setReturnedAt(new \DateTimeImmutable());
        $driver->setCurrentVehicle(null);
        $driver->touch();

        try {
            $entityManager->flush();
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
                'departureAt' => $checklist->getDepartureAt()->format(DATE_ATOM),
                'returnedAt' => $checklist->getReturnedAt()->format(DATE_ATOM),
            ],
        ]);
    }

    /**
     * @return array{trunk: UploadedFile, hood: UploadedFile, rightSide: UploadedFile, leftSide: UploadedFile, front: UploadedFile, odometer: UploadedFile}|JsonResponse
     */
    private function validatedPhotos(Request $request): array|JsonResponse
    {
        $photos = [];
        foreach (self::PHOTO_FIELDS as $key => $label) {
            $file = $request->files->get($key);
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                return $this->response($request, ['message' => sprintf('Envie a foto obrigatoria: %s.', $label)], 400);
            }

            $size = $file->getSize();
            if (null === $size || $size > self::MAX_PHOTO_BYTES) {
                return $this->response($request, ['message' => sprintf('A foto de %s deve ter no maximo 8 MB.', $label)], 413);
            }

            if (!isset(self::PHOTO_EXTENSIONS[$file->getMimeType() ?? ''])) {
                return $this->response($request, ['message' => sprintf('A foto de %s deve ser JPG, PNG ou WebP.', $label)], 415);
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
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Nao foi possivel preparar o armazenamento privado das fotos.');
        }

        $storedPhotos = [];
        try {
            foreach ($photos as $key => $photo) {
                $extension = self::PHOTO_EXTENSIONS[$photo->getMimeType() ?? ''];
                $filename = sprintf('%s-%s.%s', $stage, $key, $extension);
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
            $path = $directory.DIRECTORY_SEPARATOR.$filename;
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
        return rtrim($this->driverChecklistUploadDir, DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR
            .$storageKey;
    }

    private function parseOdometerKm(Request $request): ?int
    {
        $value = filter_var($request->request->get('odometerKm'), FILTER_VALIDATE_INT);

        return false !== $value && $value >= 0 && $value <= 9_999_999 ? $value : null;
    }

    /**
     * @return array<string, int|string>
     */
    private function openChecklistPayload(DriverVehicleChecklist $checklist): array
    {
        $vehicle = $checklist->getVehicle();

        return [
            'id' => $checklist->getId() ?? 0,
            'vehicleId' => $vehicle?->getId() ?? 0,
            'vehiclePlate' => $vehicle?->getPlate() ?? '',
            'departureOdometerKm' => $checklist->getDepartureOdometerKm(),
            'departureAt' => $checklist->getDepartureAt()->format(DATE_ATOM),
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
            $response->headers->set('Access-Control-Allow-Methods', 'GET,POST,OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type,Authorization');
            $response->headers->set('Vary', 'Origin');
        }

        return $response;
    }
}
