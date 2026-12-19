<?php

declare(strict_types=1);

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use App\Entity\Operations\Driver;
use App\Entity\Operations\Vehicle;
use App\Entity\User;
use App\Kernel;
use App\Service\AuthorizationGrantManager;
use App\Service\DriverOrganizationManager;
use App\Service\OperationalDriverSessionManager;
use App\Service\OrganizationManager;
use Doctrine\ORM\EntityManagerInterface;

require dirname(__DIR__).'/bootstrap.php';

$kernel = new Kernel('test', true);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
$entityManager = $container->get(EntityManagerInterface::class);
$command = $argv[1] ?? '';

if ('setup' === $command) {
    $author = new User();
    $suffix = bin2hex(random_bytes(4));
    $author->setFullName('Autor concorrência');
    $author->setUsername('operational_race_'.$suffix);
    $author->setEmail('operational_race_'.$suffix.'@example.test');
    $author->setPassword('not-used');
    $entityManager->persist($author);
    $entityManager->flush();
    $organizations = $container->get(OrganizationManager::class);
    $type = $organizations->createType('race_'.$suffix, 'Concorrência');
    $organization = $organizations->create('Organização concorrente', $type, null, $author);
    $container->get(AuthorizationGrantManager::class)->grant(
        $author,
        $organization,
        'driver_create',
        'education',
        'driver',
        $author,
    );
    $drivers = [];
    $vehicles = [];
    for ($index = 0; $index < 2; ++$index) {
        $driver = new Driver();
        $driver->setFullName('Motorista corrida '.$index);
        $driver->setCpf(str_pad((string) random_int(0, 99_999_999_999), 11, '0', \STR_PAD_LEFT));
        $driver->setCnh('CNH-'.bin2hex(random_bytes(5)));
        $driver->setCnhExpiryDate(new DateTimeImmutable('2035-12-31'));
        $driver->setCnhCategory('D');
        $driver->setAdministrativeModule('education');
        $entityManager->persist($driver);
        $drivers[] = $driver;

        $vehicle = new Vehicle();
        $vehicle->setPlate('RAC'.strtoupper(bin2hex(random_bytes(3))));
        $vehicle->setModel('Veículo corrida '.$index);
        $vehicle->setCapacity(10);
        $vehicle->setOperationalStatus('Ativo');
        $vehicle->setRequiredCnhCategory('B');
        $entityManager->persist($vehicle);
        $vehicles[] = $vehicle;
    }
    $entityManager->flush();
    foreach ($drivers as $driver) {
        $container->get(DriverOrganizationManager::class)->assign($driver, $organization, $author);
    }
    $entityManager->flush();
    echo json_encode([
        'authorId' => $author->getId(),
        'organizationId' => $organization->getId(),
        'typeId' => $type->getId(),
        'driverIds' => array_map(static fn (Driver $driver): int => $driver->getId() ?? 0, $drivers),
        'vehicleIds' => array_map(static fn (Vehicle $vehicle): int => $vehicle->getId() ?? 0, $vehicles),
    ], \JSON_THROW_ON_ERROR);
    exit(0);
}

if ('open' === $command) {
    $applicationName = (string) $argv[2];
    $barrierKey = (int) $argv[3];
    $driverId = (int) $argv[4];
    $vehicleId = (int) $argv[5];
    $entityManager->getConnection()->executeStatement(
        \sprintf('SET application_name = %s', $entityManager->getConnection()->quote($applicationName)),
    );
    $entityManager->getConnection()->executeQuery('SELECT pg_advisory_lock(?)', [$barrierKey])->fetchOne();
    try {
        $driver = $entityManager->find(Driver::class, $driverId);
        $vehicle = $entityManager->find(Vehicle::class, $vehicleId);
        if (!$driver instanceof Driver || !$vehicle instanceof Vehicle) {
            throw new RuntimeException('Entidades da corrida não encontradas.');
        }
        $container->get(OperationalDriverSessionManager::class)->open($driver, $vehicle);
        echo 'ok';
    } catch (DomainException $exception) {
        echo 'conflict';
    } finally {
        $entityManager->getConnection()->executeQuery('SELECT pg_advisory_unlock(?)', [$barrierKey])->fetchOne();
    }
    exit(0);
}

fwrite(\STDERR, "Comando inválido.\n");
exit(2);
