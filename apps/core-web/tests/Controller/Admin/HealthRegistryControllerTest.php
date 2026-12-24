<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Health\Appointment;
use App\Entity\Health\HealthProfessional;
use App\Entity\Health\HealthUnit;
use App\Entity\Health\Patient;
use App\Entity\Health\SanitaryTransport;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class HealthRegistryControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();

        /** @var UserRepository $userRepository */
        $userRepository = $this->client->getContainer()->get(UserRepository::class);
        /** @var User $user */
        $user = $userRepository->findOneByUsername('jane_admin');
        $this->client->loginUser($user);
    }

    public function testAdminHealthUnitIndex(): void
    {
        $this->assertRegistryVisualShell('/pt_BR/admin/health/unidades-saude', 'Unidades de saude');
    }

    public function testAdminCreateHealthUnit(): void
    {
        $cnesCode = 'CNES-'.mt_rand();
        $unitName = 'Unidade teste '.mt_rand();

        $this->client->request('GET', '/pt_BR/admin/health/unidades-saude/new');
        $this->assertSelectorTextContains('h1', 'Incluir novo unidades de saude');
        $this->client->submitForm('Salvar registro', [
            'education_entity[unitName]' => $unitName,
            'education_entity[cnesCode]' => $cnesCode,
            'education_entity[address]' => 'Avenida Central, 200',
            'education_entity[managerName]' => 'Ana Gestora',
            'education_entity[unitType]' => 'UBS',
            'education_entity[status]' => 'Ativa',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/health/unidades-saude', Response::HTTP_SEE_OTHER);

        $unit = $this->findHealthUnitByCnesCode($cnesCode);

        $this->assertNotNull($unit);
        $this->assertSame($unitName, $unit->getUnitName());
        $this->assertTrue($unit->isActive());
    }

    public function testAdminEditHealthUnit(): void
    {
        $unit = $this->createHealthUnitFixture();
        $newUnitName = 'Unidade atualizada '.mt_rand();

        $this->client->request('GET', sprintf('/pt_BR/admin/health/unidades-saude/%d/edit', $unit->getId()));
        $this->client->submitForm('Salvar alteracoes', [
            'education_entity[unitName]' => $newUnitName,
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/health/unidades-saude', Response::HTTP_SEE_OTHER);

        $updatedUnit = $this->findHealthUnitByCnesCode($unit->getCnesCode());

        $this->assertNotNull($updatedUnit);
        $this->assertSame($newUnitName, $updatedUnit->getUnitName());
    }

    public function testAdminInactivateHealthUnit(): void
    {
        $unit = $this->createHealthUnitFixture();
        $crawler = $this->client->request('GET', sprintf('/pt_BR/admin/health/unidades-saude/%d/edit', $unit->getId()));

        $form = $crawler->filter(sprintf('form[action="/pt_BR/admin/health/unidades-saude/%d/inactivate"]', $unit->getId()))->form();
        $this->client->submit($form);

        $this->assertResponseRedirects('/pt_BR/admin/health/unidades-saude', Response::HTTP_SEE_OTHER);

        $inactivatedUnit = $this->findHealthUnitByCnesCode($unit->getCnesCode());

        $this->assertNotNull($inactivatedUnit);
        $this->assertFalse($inactivatedUnit->isActive());
    }

    public function testAdminPatientIndexVisual(): void
    {
        $this->assertRegistryVisualShell('/pt_BR/admin/health/pacientes', 'Pacientes');
    }

    public function testAdminCreatePatient(): void
    {
        $unit = $this->createHealthUnitFixture();
        $documentNumber = 'DOC-'.mt_rand();
        $fullName = 'Paciente teste '.mt_rand();

        $this->client->request('GET', '/pt_BR/admin/health/pacientes/new');
        $this->assertSelectorTextContains('h1', 'Incluir novo pacientes');
        $this->client->submitForm('Salvar registro', [
            'education_entity[fullName]' => $fullName,
            'education_entity[documentNumber]' => $documentNumber,
            'education_entity[birthDate]' => '1990-05-12',
            'education_entity[referenceUnit]' => (string) $unit->getId(),
            'education_entity[primaryContact]' => '(83) 98888-1010',
            'education_entity[status]' => 'Ativo',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/health/pacientes', Response::HTTP_SEE_OTHER);

        $patient = $this->findPatientByDocumentNumber($documentNumber);

        $this->assertNotNull($patient);
        $this->assertSame($fullName, $patient->getFullName());
        $this->assertSame($unit->getId(), $patient->getReferenceUnit()?->getId());
    }

    public function testAdminCanViewPatientAndRelatedUnit(): void
    {
        $unit = $this->createHealthUnitFixture();
        $patient = $this->createPatientFixture($unit);
        $this->client->request('GET', '/pt_BR/admin/health/pacientes/'.$patient->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', $patient->getFullName());
        self::assertSelectorTextContains('dl', $unit->getUnitName());
        self::assertSelectorExists('a[href="/pt_BR/admin/health/pacientes/'.$patient->getId().'/edit"]');
    }

    public function testAdminAppointmentIndexVisual(): void
    {
        $this->assertRegistryVisualShell('/pt_BR/admin/health/agendamentos', 'Agendamentos');
    }

    public function testAdminCreateAppointment(): void
    {
        $unit = $this->createHealthUnitFixture();
        $patient = $this->createPatientFixture($unit);
        $professional = $this->createHealthProfessionalFixture($unit);
        $specialty = 'Especialidade teste '.mt_rand();

        $this->client->request('GET', '/pt_BR/admin/health/agendamentos/new');
        $this->assertSelectorTextContains('h1', 'Incluir novo agendamentos');
        $this->client->submitForm('Salvar registro', [
            'education_entity[patient]' => (string) $patient->getId(),
            'education_entity[professional]' => (string) $professional->getId(),
            'education_entity[specialty]' => $specialty,
            'education_entity[appointmentAt]' => '2026-06-02T09:30',
            'education_entity[appointmentType]' => 'Consulta',
            'education_entity[status]' => 'Agendado',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/health/agendamentos', Response::HTTP_SEE_OTHER);

        $appointment = $this->findAppointment($patient, $professional, $specialty);

        $this->assertNotNull($appointment);
        $this->assertSame('Consulta', $appointment->getAppointmentType());
        $this->assertSame('Agendado', $appointment->getStatus());
        $this->client->request('GET', '/pt_BR/admin/health/agendamentos/'.$appointment->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('dl', '02/06/2026 09:30');
        self::assertSelectorTextContains('dl', $patient->getFullName());
    }

    public function testAdminSanitaryTransportIndexVisual(): void
    {
        $this->assertRegistryVisualShell('/pt_BR/admin/health/transporte-sanitario', 'Transporte sanitario');
    }

    public function testAdminCreateSanitaryTransport(): void
    {
        $patient = $this->createPatientFixture($this->createHealthUnitFixture());
        $destination = 'Destino teste '.mt_rand();

        $this->client->request('GET', '/pt_BR/admin/health/transporte-sanitario/new');
        $this->assertSelectorTextContains('h1', 'Incluir novo transporte sanitario');
        $this->client->submitForm('Salvar registro', [
            'education_entity[patient]' => (string) $patient->getId(),
            'education_entity[origin]' => 'Origem teste',
            'education_entity[destination]' => $destination,
            'education_entity[transportDate]' => '2026-06-03',
            'education_entity[vehicle]' => 'Van 07',
            'education_entity[priority]' => 'Alta',
        ]);

        $this->assertResponseRedirects('/pt_BR/admin/health/transporte-sanitario', Response::HTTP_SEE_OTHER);

        $transport = $this->findSanitaryTransport($patient, $destination);

        $this->assertNotNull($transport);
        $this->assertSame('Alta', $transport->getPriority());
        $this->assertSame('Van 07', $transport->getVehicle());
    }

    private function assertRegistryVisualShell(string $url, string $title): void
    {
        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', $title);
        $this->assertSelectorTextContains('h2', 'Lista paginada do cadastro');
        $this->assertSelectorExists('.content-card .table-responsive');
        $this->assertSelectorExists('.resource-actions .btn.btn-primary');
        $this->assertSelectorExists('.sidebar-card');
    }

    private function createHealthUnitFixture(): HealthUnit
    {
        $unit = new HealthUnit();
        $unit->setUnitName('Unidade fixture '.mt_rand());
        $unit->setCnesCode('FIX-'.mt_rand());
        $unit->setAddress('Endereco fixture');
        $unit->setManagerName('Gestor fixture');
        $unit->setUnitType('UBS');
        $unit->setStatus('Ativa');

        $entityManager = $this->getEntityManager();
        $entityManager->persist($unit);
        $entityManager->flush();

        return $unit;
    }

    private function createHealthProfessionalFixture(HealthUnit $unit): HealthProfessional
    {
        $professional = new HealthProfessional();
        $professional->setFullName('Profissional fixture '.mt_rand());
        $professional->setLicenseNumber('LIC-'.mt_rand());
        $professional->setSpecialty('Clinica geral');
        $professional->setHealthUnit($unit);
        $professional->setShiftSchedule('Seg a Sex 08h-12h');
        $professional->setStatus('Ativo');

        $entityManager = $this->getEntityManager();
        $entityManager->persist($professional);
        $entityManager->flush();

        return $professional;
    }

    private function createPatientFixture(HealthUnit $unit): Patient
    {
        $patient = new Patient();
        $patient->setFullName('Paciente fixture '.mt_rand());
        $patient->setDocumentNumber('PAT-'.mt_rand());
        $patient->setBirthDate(new \DateTimeImmutable('1992-02-10'));
        $patient->setReferenceUnit($unit);
        $patient->setPrimaryContact('(83) 97777-0000');
        $patient->setStatus('Ativo');

        $entityManager = $this->getEntityManager();
        $entityManager->persist($patient);
        $entityManager->flush();

        return $patient;
    }

    private function findHealthUnitByCnesCode(string $cnesCode): ?HealthUnit
    {
        return $this->getEntityManager()->getRepository(HealthUnit::class)->findOneBy(['cnesCode' => $cnesCode]);
    }

    private function findPatientByDocumentNumber(string $documentNumber): ?Patient
    {
        return $this->getEntityManager()->getRepository(Patient::class)->findOneBy(['documentNumber' => $documentNumber]);
    }

    private function findAppointment(Patient $patient, HealthProfessional $professional, string $specialty): ?Appointment
    {
        return $this->getEntityManager()->getRepository(Appointment::class)->findOneBy([
            'patient' => $patient,
            'professional' => $professional,
            'specialty' => $specialty,
        ]);
    }

    private function findSanitaryTransport(Patient $patient, string $destination): ?SanitaryTransport
    {
        return $this->getEntityManager()->getRepository(SanitaryTransport::class)->findOneBy([
            'patient' => $patient,
            'destination' => $destination,
        ]);
    }

    private function getEntityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        return $entityManager;
    }
}