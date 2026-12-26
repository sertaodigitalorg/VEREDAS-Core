<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Command;

use App\Repository\AuthorizationGrantRepository;
use App\Repository\OrganizationRepository;
use App\Repository\UserRepository;
use App\Service\AuthorizationGrantManager;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:authorization:grant',
    description: 'Cria, consulta ou revoga concessões de acesso por escopo exato',
)]
final class ManageAuthorizationGrantCommand extends Command
{
    public function __construct(
        private readonly AuthorizationGrantManager $manager,
        private readonly AuthorizationGrantRepository $grants,
        private readonly OrganizationRepository $organizations,
        private readonly UserRepository $users,
    ) {
        parent::__construct();
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Operação: create, check ou revoke')] string $operation,
        #[Argument('Usuário sujeito')] string $subjectUsername,
        #[Argument('ID da organização')] int $organizationId,
        #[Argument('Ação')] string $action,
        #[Argument('Módulo')] string $module,
        #[Argument('Recurso')] string $resource,
        #[Argument('Usuário autor')] string $authorUsername,
        #[Option('Início ISO-8601')] ?string $validFrom = null,
        #[Option('Fim exclusivo ISO-8601')] ?string $validUntil = null,
        #[Option('ID da concessão ao revogar')] ?int $grantId = null,
    ): int {
        $subject = $this->users->findOneByUsername($subjectUsername);
        $author = $this->users->findOneByUsername($authorUsername);
        $organization = $this->organizations->requireActive($organizationId);
        if (null === $subject || null === $author) {
            throw new RuntimeException('Sujeito ou autor não encontrado.');
        }

        return match (mb_strtolower($operation)) {
            'create' => $this->create($io, $subject->getId(), $organization->getId(), $action, $module, $resource, $author->getId(), $validFrom, $validUntil),
            'check' => $this->check($io, $subject->getId(), $organization->getId(), $action, $module, $resource),
            'revoke' => $this->revoke($io, $grantId, $author->getId()),
            default => throw new RuntimeException('Operação inválida; use create, check ou revoke.'),
        };
    }

    private function create(SymfonyStyle $io, ?int $subjectId, ?int $organizationId, string $action, string $module, string $resource, ?int $authorId, ?string $validFrom, ?string $validUntil): int
    {
        $subject = $this->users->find($subjectId);
        $organization = $this->organizations->find($organizationId);
        $author = $this->users->find($authorId);
        if (null === $subject || null === $organization || null === $author) {
            throw new RuntimeException('Identidade ou organização não encontrada.');
        }
        $grant = $this->manager->grant(
            $subject,
            $organization,
            $action,
            $module,
            $resource,
            $author,
            $this->date($validFrom),
            $this->date($validUntil),
        );
        $io->success(\sprintf('Concessão #%d criada.', $grant->getId()));

        return Command::SUCCESS;
    }

    private function check(SymfonyStyle $io, ?int $subjectId, ?int $organizationId, string $action, string $module, string $resource): int
    {
        $subject = $this->users->find($subjectId);
        $organization = $this->organizations->find($organizationId);
        $allowed = null !== $subject && null !== $organization
            && $this->manager->isGranted($subject, $organization, $action, $module, $resource);
        $io->writeln($allowed ? 'ALLOWED' : 'DENIED');

        return $allowed ? Command::SUCCESS : Command::FAILURE;
    }

    private function revoke(SymfonyStyle $io, ?int $grantId, ?int $authorId): int
    {
        $grant = null !== $grantId ? $this->grants->find($grantId) : null;
        $author = $this->users->find($authorId);
        if (null === $grant || null === $author) {
            throw new RuntimeException('Informe --grant-id válido ao revogar.');
        }
        $this->manager->revoke($grant, $author);
        $io->success('Concessão revogada.');

        return Command::SUCCESS;
    }

    private function date(?string $value): ?\DateTimeImmutable
    {
        if (null === $value || '' === trim($value)) {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception $exception) {
            throw new RuntimeException('Data inválida: '.$value, previous: $exception);
        }
    }
}
