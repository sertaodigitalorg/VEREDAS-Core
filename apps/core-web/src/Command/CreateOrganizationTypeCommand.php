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

use App\Service\OrganizationManager;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:organization:type-create', description: 'Cadastra um tipo configurável de organização')]
final class CreateOrganizationTypeCommand extends Command
{
    public function __construct(private readonly OrganizationManager $organizations)
    {
        parent::__construct();
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Código estável do tipo')] string $code,
        #[Argument('Nome exibido')] string $name,
    ): int {
        $type = $this->organizations->createType($code, $name);
        $io->success(\sprintf('Tipo organizacional #%d criado.', $type->getId()));

        return Command::SUCCESS;
    }
}
