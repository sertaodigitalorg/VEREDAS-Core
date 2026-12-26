<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Operations\Driver;
use App\Entity\Operations\OperationalIdentifier;
use App\Entity\Operations\Vehicle;
use App\Service\OperationalIdentifierManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class OperationalIdentifierTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private OperationalIdentifierManager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->manager = new OperationalIdentifierManager($this->em);
        $this->em->getConnection()->executeStatement('DELETE FROM operations_operational_identifier');
    }

    public function testQrIssueResolveByPayloadAndPlateNeverGrantsAuthentication(): void
    {
        $vehicle = new Vehicle();
        $vehicle->setPlate('qrf-1a21');
        $vehicle->setModel('Ambulancia Sintetica QR');
        $vehicle->setCapacity(4);
        $this->em->persist($vehicle);
        $this->em->flush();

        $qr = $this->manager->issueForVehicle($vehicle, OperationalIdentifier::TYPE_QR, null, 'Adesivo Para-brisa', 'gestor.teste');
        $payload = $this->manager->buildQrPayload($qr);

        $this->assertStringStartsWith('QR-', $qr->getCode());
        $this->assertSame('veredas://id/v1/QR/'.$qr->getCode(), $payload);
        $this->assertTrue($qr->isUsable());

        $byPayload = $this->manager->resolveByCodeOrPlate($payload);
        $this->assertIsArray($byPayload);
        $this->assertSame('identifier', $byPayload['kind']);
        $this->assertFalse($byPayload['authenticationGranted']);
        $this->assertSame('QRF1A21', $byPayload['vehicle']['plate']);

        $byPlate = $this->manager->resolveByCodeOrPlate('qrf-1a21');
        $this->assertIsArray($byPlate);
        $this->assertSame('plate', $byPlate['kind']);
        $this->assertFalse($byPlate['authenticationGranted']);
        $this->assertSame('QRF1A21', $byPlate['vehicle']['plate']);
    }

    public function testNfcAndRfidAssociationAndRevocationStopResolution(): void
    {
        $driver = new Driver();
        $driver->setFullName('Motorista Tag Sintetico');
        $driver->setCpf((string) random_int(10000000000, 99999999999));
        $driver->setCnh('CNH-'.bin2hex(random_bytes(5)));
        $driver->setCnhExpiryDate(new \DateTimeImmutable('2030-12-31'));
        $this->em->persist($driver);
        $this->em->flush();

        $nfc = $this->manager->issueForDriver($driver, OperationalIdentifier::TYPE_NFC, 'nfc-uid-04a1b2c3', 'Cracha NFC', 'jane_admin');
        $this->assertSame('NFC-UID-04A1B2C3', $nfc->getCode());
        $this->assertNotNull($this->manager->resolveByCodeOrPlate('nfc-uid-04a1b2c3'));

        $this->manager->revoke($nfc, 'Cracha extraviado', 'jane_admin');
        $this->assertFalse($nfc->isUsable());
        $this->assertSame('Cracha extraviado', $nfc->getRevocationReason());
        $this->assertSame('jane_admin', $nfc->getRevokedBy());
        $this->assertNull($this->manager->resolveByCodeOrPlate('nfc-uid-04a1b2c3'));
    }

    public function testDuplicateTagCodeIsRejected(): void
    {
        $vehicle = new Vehicle();
        $vehicle->setPlate('RFD2B22');
        $vehicle->setModel('Van Sintetica RFID');
        $vehicle->setCapacity(16);
        $this->em->persist($vehicle);
        $this->em->flush();

        $this->manager->issueForVehicle($vehicle, OperationalIdentifier::TYPE_RFID, 'rfid-998877', 'Tag Parabrisa', 'jane_admin');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->manager->issueForVehicle($vehicle, OperationalIdentifier::TYPE_RFID, 'RFID-998877', 'Tag Duplicada', 'jane_admin');
    }

    public function testUnauthenticatedResolveRequestIsRejectedWith401(): void
    {
        $this->client->request('GET', '/api/v1/supervisor/identifiers/resolve?q=QRF1A21', [], [], [
            'HTTP_ORIGIN' => 'http://localhost:4403',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }
}
