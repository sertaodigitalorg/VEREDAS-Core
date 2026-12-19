<?php

declare(strict_types=1);

require dirname(__DIR__).'/OrganizationPrototype.php';

use Prototype\Organizations\OrganizationPrototype;

$db = new PDO((string) getenv('PROTOTYPE_DATABASE_DSN'));
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$statement = $db->prepare("SELECT set_config('application_name', ?, false)");
$statement->execute([$argv[1]]);
$db->query('SELECT pg_advisory_lock(93716512)');
$db->query('SELECT pg_advisory_unlock(93716512)');

try {
    $organizations = new OrganizationPrototype($db);
    if ('parent' === $argv[2]) {
        $organizations->changeParent((int) $argv[3], (int) $argv[4], 'teste concorrente');
    } elseif ('inactivate' === $argv[2]) {
        $organizations->inactivate((int) $argv[3]);
    } else {
        throw new RuntimeException('Operação desconhecida.');
    }
    echo 'ok';
} catch (DomainException $exception) {
    echo 'conflict';
}
