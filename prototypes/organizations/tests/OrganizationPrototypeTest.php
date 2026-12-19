<?php

declare(strict_types=1);

require dirname(__DIR__).'/OrganizationPrototype.php';
require dirname(__DIR__).'/DriverAuthorizationPrototype.php';

use PHPUnit\Framework\TestCase;
use Prototype\Organizations\DriverAuthorizationPrototype;
use Prototype\Organizations\OrganizationPrototype;

final class OrganizationPrototypeTest extends TestCase
{
    private static PDO $db;
    private OrganizationPrototype $organizations;

    public static function setUpBeforeClass(): void
    {
        self::$db = new PDO((string) getenv('PROTOTYPE_DATABASE_DSN'));
        self::$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $sql = file_get_contents(dirname(__DIR__).'/schema.sql');
        if (false === $sql) {
            throw new RuntimeException('Fixture SQL não encontrada.');
        }
        self::$db->exec($sql);
    }

    protected function setUp(): void
    {
        $this->organizations = new OrganizationPrototype(self::$db);
    }

    public function testSyntheticOrganizationsCyclesAndHistory(): void
    {
        $secretary = $this->organizations->createType('Secretaria');
        $unit = $this->organizations->createType('Unidade');
        $health = $this->organizations->create('Saúde', $secretary, null, 'admin-sintetico');
        $education = $this->organizations->create('Educação', $secretary, null, 'admin-sintetico');
        $school = $this->organizations->create('Escola', $unit, $education, 'admin-sintetico');
        $department = $this->organizations->create('Setor escolar', $unit, $school, 'admin-sintetico');

        $this->assertRejected(fn () => $this->organizations->changeParent($health, $health, 'teste'));
        $this->assertRejected(fn () => $this->organizations->changeParent($education, $department, 'teste'));
        $this->assertRejected(fn () => $this->organizations->inactivate($education));
        $this->organizations->changeParent($school, $health, 'outro-autor');
        $this->organizations->changeParent($school, $health, 'sem-alteracao');

        $statement = self::$db->prepare(
            'SELECT parent_id, author, valid_from, valid_until FROM prototype_organization_parent_history
             WHERE organization_id = ? ORDER BY id',
        );
        $statement->execute([$school]);
        $history = $statement->fetchAll(PDO::FETCH_ASSOC);
        self::assertCount(2, $history);
        self::assertSame($education, (int) $history[0]['parent_id']);
        self::assertSame($health, (int) $history[1]['parent_id']);
        self::assertSame('admin-sintetico', $history[0]['author']);
        self::assertSame('outro-autor', $history[1]['author']);
        self::assertSame($history[0]['valid_until'], $history[1]['valid_from']);
        self::assertNull($history[1]['valid_until']);

        $this->organizations->inactivate($education);
        $this->assertRejected(fn () => $this->organizations->create('Invalida', $unit, $education, 'teste'));
    }

    public function testRollbackIncludesParentAndHistory(): void
    {
        $type = $this->organizations->createType('Tipo rollback');
        $parent = $this->organizations->create('Superior rollback', $type, null, 'teste');
        $child = $this->organizations->create('Filha rollback', $type, null, 'teste');
        self::$db->exec(
            "ALTER TABLE prototype_organization_parent_history ADD CONSTRAINT prototype_reject_author CHECK (author <> 'falhar')",
        );

        try {
            $this->organizations->changeParent($child, $parent, 'falhar');
            self::fail('A restrição deveria provocar erro.');
        } catch (PDOException) {
            $statement = self::$db->prepare('SELECT parent_id FROM prototype_organization WHERE id = ?');
            $statement->execute([$child]);
            self::assertNull($statement->fetchColumn());
            $statement = self::$db->prepare(
                'SELECT count(*) FROM prototype_organization_parent_history WHERE organization_id = ? AND valid_until IS NULL',
            );
            $statement->execute([$child]);
            self::assertSame(1, (int) $statement->fetchColumn());
        }
    }

    public function testOppositeConcurrentChangesCannotCreateCycle(): void
    {
        $type = $this->organizations->createType('Tipo concorrencia');
        $a = $this->organizations->create('A', $type, null, 'teste');
        $b = $this->organizations->create('B', $type, null, 'teste');
        $results = $this->race(['parent', $a, $b], ['parent', $b, $a]);
        sort($results);
        self::assertSame(['conflict', 'ok'], $results);

        $statement = self::$db->prepare('SELECT count(*) FROM prototype_organization WHERE id IN (?, ?) AND parent_id IS NOT NULL');
        $statement->execute([$a, $b]);
        self::assertSame(1, (int) $statement->fetchColumn());
    }

    public function testConcurrentInactivationAndReparenting(): void
    {
        $type = $this->organizations->createType('Tipo inativacao');
        $parent = $this->organizations->create('Superior concorrente', $type, null, 'teste');
        $child = $this->organizations->create('Filha concorrente', $type, null, 'teste');
        $results = $this->race(['inactivate', $parent, 0], ['parent', $child, $parent]);
        sort($results);
        self::assertSame(['conflict', 'ok'], $results);

        $statement = self::$db->prepare(
            'SELECT count(*) FROM prototype_organization child
             JOIN prototype_organization parent ON child.parent_id = parent.id
             WHERE child.active AND NOT parent.active AND parent.id = ?',
        );
        $statement->execute([$parent]);
        self::assertSame(0, (int) $statement->fetchColumn());
    }

    public function testSyntheticHealthDriverCreationDelegation(): void
    {
        $type = $this->organizations->createType('Tipo concessao');
        $health = $this->organizations->create('Saúde concessao', $type, null, 'teste');
        $education = $this->organizations->create('Educação concessao', $type, null, 'teste');
        $statement = self::$db->prepare('INSERT INTO prototype_subject (role) VALUES (?) RETURNING id');
        $subjects = [];
        foreach (['gestor', 'supervisor', 'operador', 'supervisor'] as $role) {
            $statement->execute([$role]);
            $subjects[] = (int) $statement->fetchColumn();
        }
        [$manager, $supervisor, $operator, $other] = $subjects;
        $statement = self::$db->prepare(
            "INSERT INTO prototype_grant (subject_id, organization_id, action, module, resource, granted_by)
             VALUES (?, ?, ?, 'operacoes', 'motorista', ?)",
        );
        foreach (['driver_create', 'delegate_driver_create'] as $action) {
            $statement->execute([$manager, $health, $action, $manager]);
        }
        $authorization = new DriverAuthorizationPrototype(self::$db);
        $authorization->createDriver($manager, $health, 'Motorista do gestor');
        foreach ([$supervisor, $operator, $other] as $subject) {
            $this->assertRejected(fn () => $authorization->createDriver($subject, $health, 'Sem concessão'));
        }
        $this->assertRejected(fn () => $authorization->createDriver($manager, $education, 'Outro órgão'));

        $authorization->delegateCreation($manager, $supervisor, $health);
        $authorization->createDriver($supervisor, $health, 'Motorista do supervisor');
        $this->assertRejected(fn () => $authorization->delegateCreation($supervisor, $operator, $health));
        $this->assertRejected(fn () => $authorization->createDriver($operator, $health, 'Operador sem concessão'));
        $this->assertRejected(fn () => $authorization->createDriver($other, $health, 'Outro supervisor'));
        $this->assertRejected(fn () => $authorization->createDriver($supervisor, $education, 'Educação sem concessão'));

        $authorization->delegateCreation($manager, $operator, $health);
        $authorization->createDriver($operator, $health, 'Motorista do operador');
        $statement = self::$db->prepare(
            "SELECT count(*) FROM prototype_grant
             WHERE subject_id IN (?, ?) AND organization_id = ? AND action = 'driver_create' AND granted_by = ?",
        );
        $statement->execute([$supervisor, $operator, $health, $manager]);
        self::assertSame(2, (int) $statement->fetchColumn());
        $statement = self::$db->prepare('SELECT count(*) FROM prototype_driver WHERE organization_id = ?');
        $statement->execute([$health]);
        self::assertSame(3, (int) $statement->fetchColumn());
        $statement->execute([$education]);
        self::assertSame(0, (int) $statement->fetchColumn());
    }

    public function testSyntheticGrantsMustBeActiveAndComplete(): void
    {
        $type = $this->organizations->createType('Tipo vigencia');
        $health = $this->organizations->create('Saúde vigencia', $type, null, 'teste');
        $statement = self::$db->prepare('INSERT INTO prototype_subject (role) VALUES (?) RETURNING id');
        $subjects = [];
        foreach (['gestor', 'supervisor', 'operador', 'supervisor'] as $role) {
            $statement->execute([$role]);
            $subjects[] = (int) $statement->fetchColumn();
        }
        [$manager, $expired, $revoked, $fragments] = $subjects;
        $statement = self::$db->prepare(
            "INSERT INTO prototype_grant
             (subject_id, organization_id, action, module, resource, granted_by, valid_from, valid_until, revoked_at)
             VALUES (?, ?, ?, ?, ?, ?, statement_timestamp() - interval '2 minutes',
                 CASE WHEN ? THEN statement_timestamp() - interval '1 minute' ELSE NULL END,
                 CASE WHEN ? THEN statement_timestamp() - interval '1 minute' ELSE NULL END)",
        );
        $statement->execute([$expired, $health, 'driver_create', 'operacoes', 'motorista', $manager, 'true', 'false']);
        $statement->execute([$revoked, $health, 'driver_create', 'operacoes', 'motorista', $manager, 'false', 'true']);
        $statement->execute([$fragments, $health, 'driver_create', 'educacao', 'motorista', $manager, 'false', 'false']);
        $statement->execute([$fragments, $health, 'driver_edit', 'operacoes', 'motorista', $manager, 'false', 'false']);

        $authorization = new DriverAuthorizationPrototype(self::$db);
        foreach ([$expired, $revoked, $fragments] as $subject) {
            $this->assertRejected(fn () => $authorization->createDriver($subject, $health, 'Negado'));
        }
        $statement = self::$db->prepare('SELECT count(*) FROM prototype_driver WHERE organization_id = ?');
        $statement->execute([$health]);
        self::assertSame(0, (int) $statement->fetchColumn());
    }

    private function assertRejected(callable $operation): void
    {
        try {
            $operation();
            self::fail('A operação deveria ter sido rejeitada.');
        } catch (DomainException) {
            self::assertTrue(true);
        }
    }

    /** @param array{string, int, int} $first @param array{string, int, int} $second @return list<string> */
    private function race(array $first, array $second): array
    {
        self::$db->query('SELECT pg_advisory_lock(93716512)');
        $blocker = new PDO((string) getenv('PROTOTYPE_DATABASE_DSN'));
        $blocker->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $blocker->beginTransaction();
        $blocker->exec('LOCK TABLE prototype_organization IN SHARE ROW EXCLUSIVE MODE');
        $processes = [];
        $barrierHeld = true;
        try {
            foreach ([$first, $second] as $index => $operation) {
                $command = [PHP_BINARY, __DIR__.'/worker.php', 'issue16_worker_'.$index, ...array_map(strval(...), $operation)];
                $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                if (!is_resource($process)) {
                    throw new RuntimeException('Não foi possível iniciar o teste concorrente.');
                }
                $processes[] = [$process, $pipes];
            }

            $deadline = microtime(true) + 10;
            do {
                $count = (int) self::$db->query(
                    "SELECT count(*) FROM pg_stat_activity
                     WHERE application_name IN ('issue16_worker_0', 'issue16_worker_1') AND wait_event = 'advisory'",
                )->fetchColumn();
                if (2 === $count) {
                    break;
                }
                usleep(50000);
            } while (microtime(true) < $deadline);
            self::assertSame(2, $count, 'Os dois processos devem aguardar a barreira.');

            self::$db->query('SELECT pg_advisory_unlock(93716512)');
            $barrierHeld = false;
            $deadline = microtime(true) + 10;
            do {
                $count = (int) self::$db->query(
                    "SELECT count(*) FROM pg_stat_activity
                     WHERE application_name IN ('issue16_worker_0', 'issue16_worker_1')
                     AND wait_event_type = 'Lock' AND wait_event = 'relation'",
                )->fetchColumn();
                if (2 === $count) {
                    break;
                }
                usleep(50000);
            } while (microtime(true) < $deadline);
            self::assertSame(2, $count, 'As duas escritas devem aguardar o bloqueio da hierarquia.');
        } finally {
            if ($barrierHeld) {
                self::$db->query('SELECT pg_advisory_unlock(93716512)');
            }
            $blocker->rollBack();
        }

        $results = [];
        foreach ($processes as [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);
            self::assertSame(0, $exitCode, (string) $error);
            $results[] = $output;
        }

        return $results;
    }
}
