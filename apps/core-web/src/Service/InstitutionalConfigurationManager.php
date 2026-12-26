<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\InstitutionalConfiguration;
use Doctrine\ORM\EntityManagerInterface;

final class InstitutionalConfigurationManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function getOrDefault(): InstitutionalConfiguration
    {
        $existing = $this->entityManager->find(
            InstitutionalConfiguration::class,
            InstitutionalConfiguration::SINGLETON_ID,
        );

        return $existing instanceof InstitutionalConfiguration ? $existing : new InstitutionalConfiguration();
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return list<string> Validation errors (empty when saved successfully)
     */
    public function updateFromArray(array $input): array
    {
        $municipalityName = trim((string) ($input['municipalityName'] ?? ''));
        $stateCode = mb_strtoupper(trim((string) ($input['stateCode'] ?? '')));
        $ibgeCodeRaw = trim((string) ($input['ibgeCode'] ?? ''));
        $ibgeCode = preg_replace('/\D+/', '', $ibgeCodeRaw) ?? '';
        $cnpjRaw = trim((string) ($input['cnpj'] ?? ''));
        $cnpj = preg_replace('/\D+/', '', $cnpjRaw) ?? '';
        $timezone = trim((string) ($input['timezone'] ?? ''));
        $supportEmail = mb_strtolower(trim((string) ($input['supportEmail'] ?? '')));
        $supportPhone = trim((string) ($input['supportPhone'] ?? ''));

        $errors = [];
        if (mb_strlen($municipalityName) < 2 || mb_strlen($municipalityName) > 160) {
            $errors[] = 'Informe o nome institucional do municipio (entre 2 e 160 caracteres).';
        }
        if (1 !== preg_match('/^[A-Z]{2}$/', $stateCode)) {
            $errors[] = 'Informe a UF com exatamente 2 letras maiusculas.';
        }
        if ('' !== $ibgeCodeRaw && 7 !== \strlen($ibgeCode)) {
            $errors[] = 'O codigo IBGE deve conter exatamente 7 digitos.';
        }
        if ('' !== $cnpjRaw && 14 !== \strlen($cnpj)) {
            $errors[] = 'O CNPJ deve conter exatamente 14 digitos.';
        }
        if ('' === $timezone || !\in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            $errors[] = 'Informe um fuso horario IANA valido (ex.: America/Fortaleza).';
        }
        if ('' !== $supportEmail && false === filter_var($supportEmail, \FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Informe um e-mail institucional valido.';
        }
        if (mb_strlen($supportPhone) > 30) {
            $errors[] = 'O telefone de suporte deve ter no maximo 30 caracteres.';
        }

        if ([] !== $errors) {
            return $errors;
        }

        $config = $this->entityManager->find(
            InstitutionalConfiguration::class,
            InstitutionalConfiguration::SINGLETON_ID,
        );
        if (!$config instanceof InstitutionalConfiguration) {
            $config = new InstitutionalConfiguration();
            $this->entityManager->persist($config);
        }

        $config->setMunicipalityName($municipalityName);
        $config->setStateCode($stateCode);
        $config->setIbgeCode('' !== $ibgeCode ? $ibgeCode : null);
        $config->setCnpj('' !== $cnpj ? $cnpj : null);
        $config->setTimezone($timezone);
        $config->setSupportEmail('' !== $supportEmail ? $supportEmail : null);
        $config->setSupportPhone('' !== $supportPhone ? $supportPhone : null);
        $config->touch();

        $this->entityManager->flush();

        return [];
    }
}
