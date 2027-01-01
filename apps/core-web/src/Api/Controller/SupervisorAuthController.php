<?php

namespace App\Api\Controller;

use App\Entity\Operations\SupervisorRegistrationRequest;
use App\Entity\Operations\Supervisor;
use App\Entity\Operations\SupervisorSession;
use App\Entity\User;
use App\Service\SupervisorSessionAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/supervisor')]
final class SupervisorAuthController extends ApiController
{
    public function __construct(
        private readonly string $supervisorPwaOrigin,
        private readonly string $managerPwaOrigin,
        private readonly bool $publicManagerRegistrationEnabled = false,
    ) {
    }

    #[Route('/registration-policy', name: 'api_supervisor_registration_policy', methods: ['GET', 'OPTIONS'])]
    public function registrationPolicy(Request $request): JsonResponse
    {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        return $this->response($request, [
            'publicManagerRegistrationEnabled' => $this->publicManagerRegistrationEnabled,
            'publicSupervisorRegistrationEnabled' => true,
        ]);
    }

    #[Route('/registrations', name: 'api_supervisor_register', methods: ['POST', 'OPTIONS'])]
    public function register(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        $managerRequest = $request->headers->get('Origin') === $this->managerPwaOrigin;
        if ($managerRequest && !$this->publicManagerRegistrationEnabled) {
            return $this->response($request, [
                'message' => 'Solicitacao publica de gestor desabilitada pela politica institucional. Solicite o cadastro a administracao.',
            ], 403);
        }
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)
            || !is_string($payload['fullName'] ?? null)
            || !is_string($payload['cpf'] ?? null)
            || !is_string($payload['phone'] ?? null)
            || !is_string($payload['email'] ?? null)
            || !is_string($payload['username'] ?? null)
            || !is_string($payload['password'] ?? null)
        ) {
            return $this->response($request, ['message' => 'Preencha todos os dados do cadastro.'], 400);
        }

        $fullName = trim($payload['fullName']);
        $cpf = preg_replace('/\D+/', '', $payload['cpf']) ?? '';
        $phone = trim($payload['phone']);
        $email = mb_strtolower(trim($payload['email']));
        $username = mb_strtolower(trim($payload['username']));
        $password = $payload['password'];
        $jobTitle = is_string($payload['jobTitle'] ?? null) ? trim($payload['jobTitle']) : '';

        if ($managerRequest && ('' === $jobTitle || mb_strlen($jobTitle) > 120)) {
            return $this->response($request, ['message' => 'Informe sua função em até 120 caracteres.'], 422);
        }

        if (mb_strlen($fullName) < 3
            || mb_strlen($fullName) > 255
            || 11 !== strlen($cpf)
            || '' === $phone
            || mb_strlen($phone) > 30
            || false === filter_var($email, FILTER_VALIDATE_EMAIL)
            || mb_strlen($email) > 180
            || mb_strlen($username) < 3
            || mb_strlen($username) > 50
            || mb_strlen($password) < 8
        ) {
            return $this->response($request, ['message' => 'Confira os dados e use uma senha com pelo menos 8 caracteres.'], 422);
        }

        $userRepository = $entityManager->getRepository(User::class);
        $supervisorRepository = $entityManager->getRepository(Supervisor::class);
        $registrationRepository = $entityManager->getRepository(SupervisorRegistrationRequest::class);
        $existingSupervisorCpf = $registrationRepository->findOneBy([
            'cpf' => $cpf,
            'status' => [
                SupervisorRegistrationRequest::STATUS_PENDING,
                SupervisorRegistrationRequest::STATUS_APPROVED,
            ],
        ]);
        if (null !== $userRepository->findOneBy(['username' => $username])
            || null !== $userRepository->findOneBy(['email' => $email])
            || null !== $supervisorRepository->findOneBy(['cpf' => $cpf])
            || null !== $existingSupervisorCpf
            || null !== $registrationRepository->findOneBy([
                'username' => $username,
                'status' => SupervisorRegistrationRequest::STATUS_PENDING,
            ])
            || null !== $registrationRepository->findOneBy([
                'email' => $email,
                'status' => SupervisorRegistrationRequest::STATUS_PENDING,
            ])
        ) {
            return $this->response($request, ['message' => 'Ja existe uma conta ou solicitacao pendente com esses dados.'], 409);
        }

        $passwordUser = new User();
        $registration = new SupervisorRegistrationRequest();
        $registration->setManagerRequest($managerRequest);
        if ($managerRequest) {
            $registration->setJobTitle($jobTitle);
        }
        $registration->setFullName($fullName);
        $registration->setCpf($cpf);
        $registration->setPhone($phone);
        $registration->setEmail($email);
        $registration->setUsername($username);
        $registration->setPasswordHash($passwordHasher->hashPassword($passwordUser, $password));

        $entityManager->persist($registration);
        $entityManager->flush();

        return $this->response($request, [
            'message' => 'Cadastro enviado para aprovacao da central. Voce podera entrar depois da aprovacao.',
        ], 202);
    }

    #[Route('/auth/login', name: 'api_supervisor_login', methods: ['POST', 'OPTIONS'])]
    public function login(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        SupervisorSessionAuthenticator $authenticator,
    ): JsonResponse {
        if ($request->isMethod('OPTIONS')) {
            return $this->preflight($request);
        }

        if (!$this->hasAllowedOrigin($request)) {
            return $this->response($request, ['message' => 'Origem nao autorizada.'], 403);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)
            || !is_string($payload['identifier'] ?? null)
            || !is_string($payload['password'] ?? null)
            || '' === trim($payload['identifier'])
            || '' === $payload['password']
        ) {
            return $this->response($request, ['message' => 'Informe usuario ou e-mail e senha.'], 400);
        }

        $identifier = mb_strtolower(trim($payload['identifier']));
        $field = str_contains($identifier, '@') ? 'email' : 'username';
        $supervisor = $entityManager->getRepository(User::class)->findOneBy([$field => $identifier]);

        if (!$supervisor instanceof User
            || !$supervisor->isActive()
            || !$authenticator->allowsPortal($supervisor, $request)
            || !$passwordHasher->isPasswordValid($supervisor, $payload['password'])
        ) {
            return $this->response($request, ['message' => 'Usuario/senha incorretos ou cadastro ainda nao aprovado.'], 401);
        }

        $token = bin2hex(random_bytes(32));
        $expiresAt = new \DateTimeImmutable('+12 hours');
        $session = new SupervisorSession();
        $session->setSupervisor($supervisor);
        $session->setTokenHash(hash('sha256', $token));
        $session->setExpiresAt($expiresAt);
        $entityManager->persist($session);
        $entityManager->flush();

        return $this->response($request, [
            'accessToken' => $token,
            'expiresAt' => $expiresAt->format(DATE_ATOM),
            'supervisor' => [
                'id' => $supervisor->getId(),
                'fullName' => $supervisor->getFullName(),
                'username' => $supervisor->getUsername(),
                'isManager' => $supervisor->canManageOperations(),
            ],
        ]);
    }

    #[Route('/auth/session', name: 'api_supervisor_session', methods: ['GET', 'OPTIONS'])]
    public function session(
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
        if (null === $session || null === $session->getSupervisor()) {
            return $this->response($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }

        $supervisor = $session->getSupervisor();

        return $this->response($request, [
            'expiresAt' => $session->getExpiresAt()?->format(DATE_ATOM),
            'supervisor' => [
                'id' => $supervisor->getId(),
                'fullName' => $supervisor->getFullName(),
                'username' => $supervisor->getUsername(),
                'isManager' => $supervisor->canManageOperations(),
            ],
        ]);
    }

    #[Route('/auth/logout', name: 'api_supervisor_logout', methods: ['POST', 'OPTIONS'])]
    public function logout(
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
            return $this->response($request, ['message' => 'Sessao invalida ou expirada.'], 401);
        }

        $entityManager->remove($session);
        $entityManager->flush();

        return $this->response($request, ['ok' => true]);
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
