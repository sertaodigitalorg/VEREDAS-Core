<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\EventSubscriber;

use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleErrorEvent;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Surfaces clearer messages when the configured database driver extension is not enabled.
 *
 * @author Javier Eguiluz <javier.eguiluz@gmail.com>
 */
final readonly class CheckRequirementsSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    // Event Subscribers must define this method to declare the events they
    // listen to. You can listen to several events, execute more than one method
    // for each event and set the priority of each event too.
    // See https://symfony.com/doc/current/event_dispatcher.html#creating-an-event-subscriber
    public static function getSubscribedEvents(): array
    {
        return [
            // Errors are one of the events defined by the Console. See the
            // rest here: https://symfony.com/doc/current/components/console/events.html
            ConsoleEvents::ERROR => 'handleConsoleError',
            // See: https://symfony.com/doc/current/components/http_kernel.html#component-http-kernel-event-table
            KernelEvents::EXCEPTION => 'handleKernelException',
        ];
    }

    /**
     * Shows a clearer extension-level message for database console commands.
     */
    public function handleConsoleError(ConsoleErrorEvent $event): void
    {
        $commandNames = ['doctrine:fixtures:load', 'doctrine:database:create', 'doctrine:schema:create', 'doctrine:database:drop'];

        if ($event->getCommand() && \in_array($event->getCommand()->getName(), $commandNames, true)) {
            $message = $this->getMissingDatabaseExtensionMessage();

            if (null !== $message) {
                $io = new SymfonyStyle($event->getInput(), $event->getOutput());
                $io->error($message);
            }
        }
    }

    /**
     * Rewrites driver-level errors when the configured PHP extension is missing.
     */
    public function handleKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        // Since any exception thrown during a Twig template rendering is wrapped
        // in a Twig_Error_Runtime, we must get the original exception.
        $previousException = $exception->getPrevious();

        // Driver exception may happen in controller or in twig template rendering
        $isDriverException = ($exception instanceof DriverException || $previousException instanceof DriverException);

        $message = $this->getMissingDatabaseExtensionMessage();

        if ($isDriverException && null !== $message) {
            $event->setThrowable(new \Exception($message));
        }
    }

    /**
     * Returns a targeted message for the configured database driver when its PHP extension is missing.
     */
    private function getMissingDatabaseExtensionMessage(): ?string
    {
        $connectionParams = $this->entityManager->getConnection()->getParams();
        $driver = (string) ($connectionParams['driver'] ?? parse_url((string) ($connectionParams['url'] ?? ''), PHP_URL_SCHEME) ?? '');

        if (\in_array($driver, ['pdo_sqlite', 'sqlite', 'sqlite3'], true) && !\extension_loaded('sqlite3')) {
            return 'PHP extension "sqlite3" must be enabled because the current VEREDAS Core connection is configured for SQLite.';
        }

        if (\in_array($driver, ['pdo_pgsql', 'pgsql', 'postgres', 'postgresql'], true) && !\extension_loaded('pdo_pgsql')) {
            return 'PHP extension "pdo_pgsql" must be enabled because VEREDAS Core is configured to use PostgreSQL as its main database.';
        }

        return null;
    }
}
