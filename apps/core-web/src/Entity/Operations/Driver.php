<?php

namespace App\Entity\Operations;

use App\Entity\Education\AbstractEducationEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'operations_driver')]
#[ORM\UniqueConstraint(name: 'uniq_operations_driver_cpf', columns: ['cpf'])]
#[ORM\UniqueConstraint(name: 'uniq_operations_driver_cnh', columns: ['cnh'])]
#[UniqueEntity(fields: ['username'], message: 'Este nome de usuario ja esta cadastrado.')]
#[UniqueEntity(fields: ['cpf'], message: 'Este CPF ja esta cadastrado.')]
#[UniqueEntity(fields: ['cnh'], message: 'Esta CNH ja esta cadastrada.')]
class Driver extends AbstractEducationEntity implements PasswordAuthenticatedUserInterface
{
    #[ORM\Column(type: Types::STRING, length: 80, unique: true, nullable: true)]
    private ?string $username = null;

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

    #[ORM\ManyToOne(targetEntity: Vehicle::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Vehicle $currentVehicle = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $passwordHash = null;

    #[Assert\Length(min: 8)]
    private ?string $plainPassword = null;

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(?string $username): void
    {
        $normalized = null !== $username ? mb_strtolower(trim($username)) : '';
        $this->username = '' !== $normalized ? $normalized : null;
    }

    public function getUserIdentifier(): string
    {
        return $this->username ?? '';
    }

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
        $this->cpf = preg_replace('/\D+/', '', $cpf) ?? '';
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

    public function getCurrentVehicle(): ?Vehicle
    {
        return $this->currentVehicle;
    }

    public function setCurrentVehicle(?Vehicle $currentVehicle): void
    {
        $this->currentVehicle = $currentVehicle;
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    public function setPasswordHash(?string $passwordHash): void
    {
        $this->passwordHash = $passwordHash;
    }

    public function getPlainPassword(): ?string
    {
        return $this->plainPassword;
    }

    public function setPlainPassword(?string $plainPassword): void
    {
        $this->plainPassword = $plainPassword;
    }

    public function eraseCredentials(): void
    {
        $this->plainPassword = null;
    }
}
