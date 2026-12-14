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

use App\Entity\User;
use App\Repository\OrganizationRepository;
use App\Repository\OrganizationTypeRepository;
use App\Repository\UserRepository;
use App\Service\OrganizationManager;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:organization:create', description: 'Cadastra uma organização com superior opcional')]
final class CreateOrganizationCommand extends Command
{
    public function __construct(
        private readonly OrganizationManager $manager,
        private readonly OrganizationTypeRepository $types,
        private readonly OrganizationRepository $organizations,
        private readonly UserRepository $users,
    ) {
        parent::__construct();
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Nome da organização')] string $name,
        #[Argument('Código do tipo organizacional')] string $typeCode,
        #[Argument('Usuário autor da alteração')] string $authorUsername,
        #[Option('ID do superior, se houver')] ?int $parentId = null,
    ): int {
        $type = $this->types->findActiveByCode($typeCode);
        $author = $this->users->findOneByUsername($authorUsername);
        if (null === $type || !$author instanceof User) {
            throw new RuntimeException('Tipo organizacional ou autor não encontrado.');
        }
        $parent = null !== $parentId ? $this->organizations->requireActive($parentId) : null;
        $organization = $this->manager->create($name, $type, $parent, $author);
        $io->success(\sprintf('Organização #%d criada.', $organization->getId()));

        return Command::SUCCESS;
    }
}
