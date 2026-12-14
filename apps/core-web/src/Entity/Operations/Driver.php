<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Entity\Operations;

use App\Entity\Education\AbstractEducationEntity;
use App\Entity\Organization\Organization;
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

    #[ORM\Column(type: Types::STRING, length: 5, nullable: true)]
    private ?string $cnhCategory = null;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'organization_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Organization $organization = null;

    #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
    private ?string $administrativeModule = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $operator = null;

    #[ORM\Column(type: Types::STRING, length: 40)]
    private string $status = 'Ativo';

    #[ORM\ManyToOne(targetEntity: Vehicle::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Vehicle $currentVehicle = null;

    #[ORM\ManyToOne(targetEntity: DriverAllocation::class)]
    #[ORM\JoinColumn(name: 'current_allocation_id', nullable: true, onDelete: 'SET NULL')]
    private ?DriverAllocation $currentAllocation = null;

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
        $this->cnh = trim($cnh);
    }

    public function getCnhExpiryDate(): ?\DateTimeImmutable
    {
        return $this->cnhExpiryDate;
    }

    public function setCnhExpiryDate(?\DateTimeImmutable $cnhExpiryDate): void
    {
        $this->cnhExpiryDate = $cnhExpiryDate;
    }

    public function getCnhCategory(): ?string
    {
        return $this->cnhCategory;
    }

    public function setCnhCategory(?string $cnhCategory): void
    {
        $normalized = null === $cnhCategory ? '' : strtoupper((string) preg_replace('/\s+/', '', $cnhCategory));
        if ('' === $normalized) {
            $this->cnhCategory = null;

            return;
        }
        $categories = array_values(array_unique(str_split($normalized)));
        sort($categories);
        $normalized = implode('', $categories);
        if (!\in_array($normalized, ['A', 'B', 'AB', 'C', 'AC', 'D', 'AD', 'E', 'AE'], true)) {
            throw new \DomainException('Categoria de CNH inválida.');
        }
        $this->cnhCategory = $normalized;
    }

    public function canDriveCategory(?string $requiredCategory): bool
    {
        if (null === $requiredCategory || '' === trim($requiredCategory) || null === $this->cnhCategory) {
            return null === $requiredCategory || '' === trim($requiredCategory);
        }

        $required = strtoupper(trim($requiredCategory));
        $minimumByRequired = match ($required) {
            'A' => ['A'],
            'B' => ['B', 'C', 'D', 'E'],
            'C' => ['C', 'D', 'E'],
            'D' => ['D', 'E'],
            'E' => ['E'],
            default => [],
        };

        return [] !== array_intersect(str_split($this->cnhCategory), $minimumByRequired);
    }

    public function getOrganization(): ?Organization
    {
        return $this->organization;
    }

    public function setOrganization(?Organization $organization): void
    {
        $this->organization = $organization;
    }

    public function getAdministrativeModule(): ?string
    {
        return $this->administrativeModule;
    }

    public function setAdministrativeModule(?string $administrativeModule): void
    {
        $administrativeModule = null === $administrativeModule ? '' : mb_strtolower(trim($administrativeModule));
        if ('' !== $administrativeModule && !\in_array($administrativeModule, ['education', 'health'], true)) {
            throw new \DomainException('Módulo administrativo inválido.');
        }
        $this->administrativeModule = '' === $administrativeModule ? null : $administrativeModule;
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

    public function getCurrentAllocation(): ?DriverAllocation
    {
        return $this->currentAllocation;
    }

    public function setCurrentAllocation(?DriverAllocation $currentAllocation): void
    {
        $this->currentAllocation = $currentAllocation;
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
