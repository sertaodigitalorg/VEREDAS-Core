<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Education\AbstractEducationEntity;
use App\Entity\Operations\Supervisor;
use App\Entity\Operations\SupervisorSession;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;

final readonly class AccountLifecycleManager
{
    public const MIN_PASSWORD_LENGTH = 8;

    /** @var list<string> */
    public const KNOWN_ROLES = [
        User::ROLE_ADMIN,
        User::ROLE_MANAGER,
        User::ROLE_OPERATIONS_TECHNICIAN,
        User::ROLE_SUPERVISOR,
        User::ROLE_USER,
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Validates and normalizes direct User edits/creations in `usuarios-internos`.
     *
     * @param string[] $previousRoles
     */
    public function validateUserForm(
        User $user,
        bool $isNew,
        bool $wasActive,
        array $previousRoles,
        ?User $actor,
        FormInterface $form,
    ): void {
        $fullName = trim((string) $user->getFullName());
        $username = mb_strtolower(trim((string) $user->getUsername()));
        $email = mb_strtolower(trim((string) $user->getEmail()));
        $plainPassword = trim((string) $user->getPlainPassword());

        $user->setFullName($fullName);
        $user->setUsername($username);
        $user->setEmail($email);

        if (mb_strlen($fullName) < 3 || mb_strlen($fullName) > 255) {
            $form->get('fullName')->addError(new FormError('Informe o nome completo com 3 a 255 caracteres.'));
        }

        if ('' === $username || mb_strlen($username) < 3 || mb_strlen($username) > 50 || 1 === preg_match('/\s|[\x00-\x1F\x7F]/', $username)) {
            $form->get('username')->addError(new FormError('O nome de usuario deve ter entre 3 e 50 caracteres sem espacos.'));
        } elseif ($this->isDuplicateUserField('username', $username, $user->getId())) {
            $form->get('username')->addError(new FormError('Ja existe uma conta com este nome de usuario.'));
        }

        if ('' === $email || mb_strlen($email) > 180 || false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $form->get('email')->addError(new FormError('Informe um e-mail valido.'));
        } elseif ($this->isDuplicateUserField('email', $email, $user->getId())) {
            $form->get('email')->addError(new FormError('Ja existe uma conta com este e-mail.'));
        }

        if ($isNew && '' === $plainPassword) {
            $form->get('plainPassword')->addError(new FormError('Informe uma senha para o novo usuario.'));
        } elseif ('' !== $plainPassword && mb_strlen($plainPassword) < self::MIN_PASSWORD_LENGTH) {
            $form->get('plainPassword')->addError(new FormError(\sprintf('A senha deve ter pelo menos %d caracteres.', self::MIN_PASSWORD_LENGTH)));
        }

        $roles = array_values(array_unique($user->getRoles()));
        foreach ($roles as $role) {
            if (!\in_array($role, self::KNOWN_ROLES, true)) {
                $form->get('roles')->addError(new FormError('Perfil de acesso invalido.'));
                break;
            }
        }

        // Prevent non-admin from granting ROLE_ADMIN or modifying an existing admin account
        $actorIsAdmin = null !== $actor && \in_array(User::ROLE_ADMIN, $actor->getRoles(), true);
        if (!$actorIsAdmin && (\in_array(User::ROLE_ADMIN, $roles, true) || \in_array(User::ROLE_ADMIN, $previousRoles, true))) {
            $form->get('roles')->addError(new FormError('Apenas administradores podem gerenciar o perfil Administrador.'));
        }

        // Guard against removing ROLE_ADMIN from or inactivating the last active administrator
        $wasActiveAdmin = !$isNew && $wasActive && \in_array(User::ROLE_ADMIN, $previousRoles, true);
        $remainsActiveAdmin = $user->isActive() && \in_array(User::ROLE_ADMIN, $roles, true);
        if ($wasActiveAdmin && !$remainsActiveAdmin && 0 === $this->countActiveAdmins($user->getId())) {
            $targetField = !$user->isActive() ? 'isActive' : 'roles';
            $form->get($targetField)->addError(new FormError('Nao e possivel inativar ou remover o perfil Administrador da ultima conta administradora ativa.'));
        }
    }

    /**
     * Validates CPF format and normalization for Supervisor/Gestor accounts.
     */
    public function validateSupervisorForm(Supervisor $supervisor, FormInterface $form): void
    {
        $cpf = preg_replace('/\D+/', '', $supervisor->getCpf()) ?? '';
        $supervisor->setCpf($cpf);

        if (11 !== \strlen($cpf) || 1 === preg_match('/^(\d)\1{10}$/', $cpf)) {
            $form->get('cpf')->addError(new FormError('Informe um CPF valido com 11 digitos.'));
        }

        $username = mb_strtolower(trim($supervisor->getUsername()));
        if ('' !== $username && 1 === preg_match('/\s|[\x00-\x1F\x7F]/', $username)) {
            $form->get('username')->addError(new FormError('O nome de usuario nao pode conter espacos.'));
        }
    }

    /**
     * Synchronizes direct User edits/status back to any linked Supervisor/Gestor record
     * and revokes active PWA sessions when the account is inactive.
     */
    public function syncUserLifecycle(User $user): void
    {
        $linkedSupervisor = $this->entityManager->getRepository(Supervisor::class)->findOneBy(['user' => $user]);
        if ($linkedSupervisor instanceof Supervisor) {
            if (null !== $user->getFullName() && '' !== trim($user->getFullName())) {
                $linkedSupervisor->setFullName($user->getFullName());
            }
            $linkedSupervisor->setIsActive($user->isActive());
            $linkedSupervisor->touch();
        }

        if (!$user->isActive()) {
            $this->revokeActiveSessions($user);
        }
    }

    /**
     * Checks whether a record can be safely inactivated without locking out the last active admin.
     */
    public function inactivateGuardError(AbstractEducationEntity $record): ?string
    {
        $targetUser = null;
        if ($record instanceof User) {
            $targetUser = $record;
        } elseif ($record instanceof Supervisor) {
            $targetUser = $record->getUser();
        }

        if ($targetUser instanceof User
            && $targetUser->isActive()
            && \in_array(User::ROLE_ADMIN, $targetUser->getRoles(), true)
            && 0 === $this->countActiveAdmins($targetUser->getId())
        ) {
            return 'Nao e possivel inativar a ultima conta administradora ativa.';
        }

        return null;
    }

    /**
     * Performs logical inactivation with bidirectional sync and session revocation.
     */
    public function inactivate(AbstractEducationEntity $record): void
    {
        $record->setIsActive(false);
        $record->touch();

        if ($record instanceof User) {
            $this->syncUserLifecycle($record);
        } elseif ($record instanceof Supervisor && null !== $record->getUser()) {
            $record->getUser()->setIsActive(false);
            $record->getUser()->touch();
            $this->revokeActiveSessions($record->getUser());
        }
    }

    public function revokeActiveSessions(User $user): void
    {
        if (null === $user->getId()) {
            return;
        }

        $this->entityManager->createQuery('DELETE FROM '.SupervisorSession::class.' s WHERE s.supervisor = :user')
            ->setParameter('user', $user)
            ->execute();
    }

    public function countActiveAdmins(?int $excludingUserId = null): int
    {
        $count = 0;
        foreach ($this->entityManager->getRepository(User::class)->findBy(['isActive' => true]) as $candidate) {
            if (null !== $excludingUserId && $candidate->getId() === $excludingUserId) {
                continue;
            }
            if (\in_array(User::ROLE_ADMIN, $candidate->getRoles(), true)) {
                ++$count;
            }
        }

        return $count;
    }

    private function isDuplicateUserField(string $field, string $normalizedValue, ?int $excludingUserId): bool
    {
        $existing = $this->entityManager->getRepository(User::class)->findOneBy([$field => $normalizedValue]);

        return $existing instanceof User && $existing->getId() !== $excludingUserId;
    }
}
