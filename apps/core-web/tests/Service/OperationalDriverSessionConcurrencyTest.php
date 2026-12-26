<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Service;

use PHPUnit\Framework\TestCase;

final class OperationalDriverSessionConcurrencyTest extends TestCase
{
    public function testConcurrentDriverAndVehicleCollisionsAllowOneOccurrenceEach(): void
    {
        $ids = $this->worker(['setup']);
        $fixture = json_decode($ids, true, flags: \JSON_THROW_ON_ERROR);
        try {
            $driverResults = $this->race(
                [$fixture['driverIds'][0], $fixture['vehicleIds'][0]],
                [$fixture['driverIds'][0], $fixture['vehicleIds'][1]],
            );
            sort($driverResults);
            self::assertSame(['conflict', 'ok'], $driverResults);
        } finally {
            $this->cleanup($fixture);
        }

        $ids = $this->worker(['setup']);
        $fixture = json_decode($ids, true, flags: \JSON_THROW_ON_ERROR);
        try {
            $vehicleResults = $this->race(
                [$fixture['driverIds'][0], $fixture['vehicleIds'][0]],
                [$fixture['driverIds'][1], $fixture['vehicleIds'][0]],
            );
            sort($vehicleResults);
            self::assertSame(['conflict', 'ok'], $vehicleResults);
        } finally {
            $this->cleanup($fixture);
        }
    }

    /**
     * @param array{int, int} $first
     * @param array{int, int} $second
     *
     * @return list<string>
     */
    private function race(array $first, array $second): array
    {
        $pdo = $this->pdo();
        $barrier = random_int(900000, 999999);
        $pdo->exec('SELECT pg_advisory_lock('.$barrier.')');
        $processes = [];
        try {
            foreach ([$first, $second] as $index => [$driverId, $vehicleId]) {
                $name = 'operational_race_'.$index.'_'.bin2hex(random_bytes(3));
                $process = proc_open([
                    \PHP_BINARY,
                    __DIR__.'/operational_session_worker.php',
                    'open',
                    $name,
                    (string) $barrier,
                    (string) $driverId,
                    (string) $vehicleId,
                ], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                self::assertIsResource($process);
                $processes[] = [$process, $pipes, $name];
            }
            $names = array_column($processes, 2);
            $deadline = microtime(true) + 10;
            do {
                $statement = $pdo->prepare(
                    "SELECT count(*) FROM pg_stat_activity
                     WHERE application_name IN (?, ?) AND wait_event = 'advisory'",
                );
                $statement->execute($names);
                $count = (int) $statement->fetchColumn();
                if (2 === $count) {
                    break;
                }
                usleep(50000);
            } while (microtime(true) < $deadline);
            self::assertSame(2, $count, 'As duas conexões devem aguardar a barreira.');
            $pdo->exec('SELECT pg_advisory_unlock('.$barrier.')');
        } finally {
            $pdo->exec('SELECT pg_advisory_unlock('.$barrier.')');
        }

        $results = [];
        foreach ($processes as [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), (string) $error);
            $results[] = trim((string) $output);
        }

        return $results;
    }

    /** @param list<string> $arguments */
    private function worker(array $arguments): string
    {
        $process = proc_open(
            [\PHP_BINARY, __DIR__.'/operational_session_worker.php', ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), (string) $error);

        return (string) $output;
    }

    private function pdo(): \PDO
    {
        $url = parse_url((string) getenv('DATABASE_URL'));
        self::assertIsArray($url);
        $host = $url['host'] ?? 'localhost';
        $port = $url['port'] ?? 5432;
        $database = ltrim($url['path'] ?? '', '/');
        if (!str_ends_with($database, '_test_test')) {
            $database .= '_test';
        }
        $pdo = new \PDO(\sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $database), urldecode($url['user'] ?? ''), urldecode($url['pass'] ?? ''));
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        return $pdo;
    }

    /** @param array<string, mixed> $fixture */
    private function cleanup(array $fixture): void
    {
        $pdo = $this->pdo();
        $driverIds = implode(',', array_map('intval', $fixture['driverIds']));
        $vehicleIds = implode(',', array_map('intval', $fixture['vehicleIds']));
        $pdo->exec('BEGIN');
        $pdo->exec('DELETE FROM operations_driver_operational_session WHERE driver_id IN ('.$driverIds.') OR vehicle_id IN ('.$vehicleIds.')');
        $pdo->exec('DELETE FROM operations_driver_organization_period WHERE driver_id IN ('.$driverIds.')');
        $pdo->exec('DELETE FROM organization_authorization_grant WHERE organization_id = '.(int) $fixture['organizationId']);
        $pdo->exec('DELETE FROM operations_driver WHERE id IN ('.$driverIds.')');
        $pdo->exec('DELETE FROM operations_vehicle WHERE id IN ('.$vehicleIds.')');
        $pdo->exec('DELETE FROM organization_parent_period WHERE organization_id = '.(int) $fixture['organizationId']);
        $pdo->exec('DELETE FROM organization WHERE id = '.(int) $fixture['organizationId']);
        $pdo->exec('DELETE FROM organization_type WHERE id = '.(int) $fixture['typeId']);
        $pdo->exec('DELETE FROM core_user WHERE id = '.(int) $fixture['authorId']);
        $pdo->exec('COMMIT');
    }
}
