<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Singleton municipal institutional configuration (single-instance, no tenant_id).
 */
#[ORM\Entity]
#[ORM\Table(name: 'core_institutional_configuration')]
#[ORM\UniqueConstraint(name: 'uniq_core_institutional_singleton_key', columns: ['singleton_key'])]
class InstitutionalConfiguration
{
    public const SINGLETON_ID = 1;
    public const SINGLETON_KEY = 'municipal_instance';
    public const DEFAULT_TIMEZONE = 'America/Fortaleza';

    #[ORM\Id]
    #[ORM\Column(type: Types::INTEGER)]
    private int $id = self::SINGLETON_ID;

    #[ORM\Column(name: 'singleton_key', type: Types::STRING, length: 32, unique: true)]
    private string $singletonKey = self::SINGLETON_KEY;

    #[ORM\Column(name: 'municipality_name', type: Types::STRING, length: 160)]
    #[Assert\NotBlank(message: 'Informe o nome institucional do municipio.')]
    #[Assert\Length(min: 2, max: 160)]
    private string $municipalityName = 'Prefeitura Municipal';

    #[ORM\Column(name: 'state_code', type: Types::STRING, length: 2)]
    #[Assert\NotBlank(message: 'Informe a UF com 2 letras.')]
    #[Assert\Regex(pattern: '/^[A-Z]{2}$/', message: 'A UF deve conter exatamente 2 letras maiusculas.')]
    private string $stateCode = 'PB';

    #[ORM\Column(name: 'ibge_code', type: Types::STRING, length: 7, nullable: true)]
    #[Assert\Regex(pattern: '/^\d{7}$/', message: 'O codigo IBGE deve conter exatamente 7 digitos.')]
    private ?string $ibgeCode = null;

    #[ORM\Column(name: 'cnpj', type: Types::STRING, length: 14, nullable: true)]
    #[Assert\Regex(pattern: '/^\d{14}$/', message: 'O CNPJ deve conter exatamente 14 digitos.')]
    private ?string $cnpj = null;

    #[ORM\Column(name: 'timezone', type: Types::STRING, length: 64)]
    #[Assert\NotBlank(message: 'Informe o fuso horario municipal.')]
    #[Assert\Timezone(message: 'Informe um fuso horario IANA valido (ex.: America/Fortaleza).')]
    private string $timezone = self::DEFAULT_TIMEZONE;

    #[ORM\Column(name: 'support_email', type: Types::STRING, length: 180, nullable: true)]
    #[Assert\Email(message: 'Informe um e-mail institucional valido.')]
    private ?string $supportEmail = null;

    #[ORM\Column(name: 'support_phone', type: Types::STRING, length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $supportPhone = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->id = self::SINGLETON_ID;
        $this->singletonKey = self::SINGLETON_KEY;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getSingletonKey(): string
    {
        return $this->singletonKey;
    }

    public function getMunicipalityName(): string
    {
        return $this->municipalityName;
    }

    public function setMunicipalityName(string $municipalityName): void
    {
        $this->municipalityName = trim($municipalityName);
    }

    public function getStateCode(): string
    {
        return $this->stateCode;
    }

    public function setStateCode(string $stateCode): void
    {
        $this->stateCode = mb_strtoupper(trim($stateCode));
    }

    public function getIbgeCode(): ?string
    {
        return $this->ibgeCode;
    }

    public function setIbgeCode(?string $ibgeCode): void
    {
        $digits = null !== $ibgeCode ? (preg_replace('/\D+/', '', $ibgeCode) ?? '') : '';
        $this->ibgeCode = '' !== $digits ? $digits : null;
    }

    public function getCnpj(): ?string
    {
        return $this->cnpj;
    }

    public function setCnpj(?string $cnpj): void
    {
        $digits = null !== $cnpj ? (preg_replace('/\D+/', '', $cnpj) ?? '') : '';
        $this->cnpj = '' !== $digits ? $digits : null;
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function setTimezone(string $timezone): void
    {
        $this->timezone = trim($timezone);
    }

    public function getSupportEmail(): ?string
    {
        return $this->supportEmail;
    }

    public function setSupportEmail(?string $supportEmail): void
    {
        $normalized = null !== $supportEmail ? mb_strtolower(trim($supportEmail)) : '';
        $this->supportEmail = '' !== $normalized ? $normalized : null;
    }

    public function getSupportPhone(): ?string
    {
        return $this->supportPhone;
    }

    public function setSupportPhone(?string $supportPhone): void
    {
        $normalized = null !== $supportPhone ? trim($supportPhone) : '';
        $this->supportPhone = '' !== $normalized ? $normalized : null;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
