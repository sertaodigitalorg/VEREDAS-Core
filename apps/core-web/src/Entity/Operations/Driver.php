<?php

namespace App\Entity\Operations;

use App\Entity\Education\AbstractEducationEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'operations_driver')]
#[ORM\UniqueConstraint(name: 'uniq_operations_driver_cpf', columns: ['cpf'])]
#[ORM\UniqueConstraint(name: 'uniq_operations_driver_cnh', columns: ['cnh'])]
class Driver extends AbstractEducationEntity
{
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $fullName = '';

    #[ORM\Column(type: Types::STRING, length: 20)]
    private string $cpf = '';

    #[ORM\Column(type: Types::STRING, length: 30)]
    private string $cnh = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private ?\DateTimeImmutable $cnhExpiryDate = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $operator = null;

    #[ORM\Column(type: Types::STRING, length: 40)]
    private string $status = 'Ativo';

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function setFullName(string $fullName): void
    {
        $this->fullName = $fullName;
    }

    public function getCpf(): string
    {
        return $this->cpf;
    }

    public function setCpf(string $cpf): void
    {
        $this->cpf = $cpf;
    }

    public function getCnh(): string
    {
        return $this->cnh;
    }

    public function setCnh(string $cnh): void
    {
        $this->cnh = $cnh;
    }

    public function getCnhExpiryDate(): ?\DateTimeImmutable
    {
        return $this->cnhExpiryDate;
    }

    public function setCnhExpiryDate(?\DateTimeImmutable $cnhExpiryDate): void
    {
        $this->cnhExpiryDate = $cnhExpiryDate;
    }

    public function getOperator(): ?string
    {
        return $this->operator;
    }

    public function setOperator(?string $operator): void
    {
        $this->operator = null !== $operator && '' !== trim($operator) ? trim($operator) : null;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }
}
