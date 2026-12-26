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
use App\Service\OrganizationManager;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:organization:inactivate', description: 'Inativa organização sem filhas ativas')]
final class InactivateOrganizationCommand extends Command
{
    public function __construct(
        private readonly OrganizationRepository $organizations,
        private readonly OrganizationManager $manager,
    ) {
        parent::__construct();
    }

    public function __invoke(SymfonyStyle $io, #[Argument('ID da organização')] int $organizationId): int
    {
        $this->manager->inactivate($this->organizations->requireActive($organizationId));
        $io->success('Organização inativada.');

        return Command::SUCCESS;
    }
}
