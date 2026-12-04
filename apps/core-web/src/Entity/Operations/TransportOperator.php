<?php

namespace App\Entity\Operations;

use App\Entity\Education\AbstractEducationEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'operations_transport_operator')]
#[ORM\UniqueConstraint(name: 'uniq_operations_transport_operator_cnpj', columns: ['cnpj'])]
class TransportOperator extends AbstractEducationEntity
{
    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $companyName = '';

    #[ORM\Column(type: Types::STRING, length: 18)]
    private string $cnpj = '';

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $contact = '';

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $contractType = '';

    #[ORM\Column(type: Types::STRING, length: 40)]
    private string $status = 'Ativo';

    public function getCompanyName(): string
    {
        return $this->companyName;
    }

    public function setCompanyName(string $companyName): void
    {
        $this->companyName = $companyName;
    }

    public function getCnpj(): string
    {
        return $this->cnpj;
    }

    public function setCnpj(string $cnpj): void
    {
        $this->cnpj = $cnpj;
    }

    public function getContact(): string
    {
        return $this->contact;
    }

    public function setContact(string $contact): void
    {
        $this->contact = $contact;
    }

    public function getContractType(): string
    {
        return $this->contractType;
    }

    public function setContractType(string $contractType): void
    {
        $this->contractType = $contractType;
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
