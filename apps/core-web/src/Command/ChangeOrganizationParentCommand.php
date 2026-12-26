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

use App\Repository\OrganizationRepository;
use App\Repository\UserRepository;
use App\Service\OrganizationManager;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:organization:change-parent', description: 'Altera o superior de uma organização; use 0 para raiz')]
final class ChangeOrganizationParentCommand extends Command
{
    public function __construct(
        private readonly OrganizationManager $manager,
        private readonly OrganizationRepository $organizations,
        private readonly UserRepository $users,
    ) {
        parent::__construct();
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('ID da organização')] int $organizationId,
        #[Argument('ID do superior ou zero para raiz')] int $parentId,
        #[Argument('Usuário autor')] string $authorUsername,
    ): int {
        $organization = $this->organizations->requireActive($organizationId);
        $parent = 0 === $parentId ? null : $this->organizations->requireActive($parentId);
        $author = $this->users->findOneByUsername($authorUsername);
        if (null === $author) {
            throw new RuntimeException('Autor não encontrado.');
        }
        $this->manager->changeParent($organization, $parent, $author);
        $io->success('Superior alterado e histórico registrado.');

        return Command::SUCCESS;
    }
}
