<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Operations\Vehicle;
use App\Service\FleetManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FleetRegistryTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private FleetManager $fleetManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->fleetManager = new FleetManager($this->em);
        $this->em->getConnection()->executeStatement('DELETE FROM operations_vehicle_history');
        $this->em->getConnection()->executeStatement('DELETE FROM operations_vehicle');
    }

    public function testDuplicateNormalizedPlateIsRejected(): void
    {
        $first = new Vehicle();
        $first->setPlate('qwe-1a23');
        $first->setModel('VW Volksbus 15.190');
        $first->setCapacity(44);
        $first->setVehicleType('Onibus');
        $first->setAssignedDepartment('Educacao');
        $first->setGarageLocation('Garagem Central');
        $this->em->persist($first);
        $this->em->flush();

        $this->assertSame('QWE1A23', $first->getPlate());

        $duplicate = new Vehicle();
        $duplicate->setPlate('QWE1A23');
        $duplicate->setModel('Outro Onibus');
        $duplicate->setCapacity(40);
        $this->em->persist($duplicate);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->flush();
    }

    public function testDuplicateRenavamIsRejectedWhileNullRenavamIsAllowed(): void
    {
        $v1 = new Vehicle();
        $v1->setPlate('AAA1B11');
        $v1->setModel('Van Escolar 1');
        $v1->setCapacity(16);
        $v1->setRenavam(null);

        $v2 = new Vehicle();
        $v2->setPlate('BBB2C22');
        $v2->setModel('Van Escolar 2');
        $v2->setCapacity(16);
        $v2->setRenavam(null);

        $v3 = new Vehicle();
        $v3->setPlate('CCC3D33');
        $v3->setModel('Ambulancia 1');
        $v3->setCapacity(4);
        $v3->setRenavam('12345678901');

        $this->em->persist($v1);
        $this->em->persist($v2);
        $this->em->persist($v3);
        $this->em->flush();

        $v4 = new Vehicle();
        $v4->setPlate('DDD4E44');
        $v4->setModel('Ambulancia 2');
        $v4->setCapacity(4);
        $v4->setRenavam('123.456.789-01');
        $this->em->persist($v4);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->flush();
    }

    public function testVehicleHistoryTracksStatusDepartmentAndGarageTransitions(): void
    {
        $vehicle = new Vehicle();
        $vehicle->setPlate('HIS1A01');
        $vehicle->setModel('Marcopolo Volare V8L');
        $vehicle->setCapacity(28);
        $vehicle->setVehicleType('Micro-onibus');
        $vehicle->setOperationalStatus('Ativo');
        $vehicle->setAssignedDepartment('Educacao');
        $vehicle->setGarageLocation('Garagem Norte');
        $this->em->persist($vehicle);
        $this->em->flush();

        $this->fleetManager->recordSnapshot($vehicle, 'Cadastro inicial', 'jane_admin');

        $vehicle->setOperationalStatus('Em manutencao');
        $vehicle->setAssignedDepartment('Oficina Municipal');
        $vehicle->setGarageLocation('Patio Manutencao');
        $this->em->flush();

        $this->fleetManager->recordSnapshot($vehicle, 'Revisao preventiva 30.000 km', 'gestor.teste');

        $history = $this->fleetManager->historyFor($vehicle);
        $this->assertCount(2, $history);
        $this->assertSame('Em manutencao', $history[0]->getOperationalStatus());
        $this->assertSame('Oficina Municipal', $history[0]->getAssignedDepartment());
        $this->assertSame('Patio Manutencao', $history[0]->getGarageLocation());
        $this->assertSame('gestor.teste', $history[0]->getRecordedBy());
        $this->assertSame('Ativo', $history[1]->getOperationalStatus());
        $this->assertSame('Educacao', $history[1]->getAssignedDepartment());
    }

    public function testAvailabilityFiltersOutMaintenanceInactivePendingAndExpiredCrlv(): void
    {
        $reference = new \DateTimeImmutable('2026-12-24');

        $ready = new Vehicle();
        $ready->setPlate('OKK1A01');
        $ready->setModel('Ambulancia Pronta');
        $ready->setCapacity(6);
        $ready->setOperationalStatus('Ativo');
        $ready->setCrlvExpiryDate(new \DateTimeImmutable('2027-06-30'));

        $maintenance = new Vehicle();
        $maintenance->setPlate('MNT2B02');
        $maintenance->setModel('Onibus Manutencao');
        $maintenance->setCapacity(44);
        $maintenance->setOperationalStatus('Em manutencao');
        $maintenance->setCrlvExpiryDate(new \DateTimeImmutable('2027-06-30'));

        $expiredCrlv = new Vehicle();
        $expiredCrlv->setPlate('EXP3C03');
        $expiredCrlv->setModel('Van CRLV Vencido');
        $expiredCrlv->setCapacity(16);
        $expiredCrlv->setOperationalStatus('Disponivel');
        $expiredCrlv->setCrlvExpiryDate(new \DateTimeImmutable('2026-12-01'));

        $inactive = new Vehicle();
        $inactive->setPlate('INA4D04');
        $inactive->setModel('Utilitario Inativo');
        $inactive->setCapacity(5);
        $inactive->setOperationalStatus('Ativo');
        $inactive->setIsActive(false);

        foreach ([$ready, $maintenance, $expiredCrlv, $inactive] as $item) {
            $this->em->persist($item);
        }
        $this->em->flush();

        $this->assertTrue($ready->isAvailableForOperation($reference));
        $this->assertFalse($maintenance->isAvailableForOperation($reference));
        $this->assertFalse($expiredCrlv->isAvailableForOperation($reference));
        $this->assertFalse($inactive->isAvailableForOperation($reference));

        $available = $this->fleetManager->findAvailableVehicles($reference);
        $this->assertCount(1, $available);
        $this->assertSame('OKK1A01', $available[0]->getPlate());
    }
}
