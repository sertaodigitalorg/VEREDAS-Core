<?php

namespace App\Entity\Operations;

use App\Entity\Education\AbstractEducationEntity;
use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'operations_supervisor')]
#[ORM\UniqueConstraint(name: 'uniq_operations_supervisor_cpf', columns: ['cpf'])]
#[UniqueEntity(fields: ['cpf'], message: 'Este CPF ja esta cadastrado para um supervisor.')]
class Supervisor extends AbstractEducationEntity
{
    #[ORM\OneToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, unique: true, onDelete: 'SET NULL')]
    private ?User $user = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 255)]
    private string $fullName = '';

    #[ORM\Column(type: Types::STRING, length: 11)]
    #[Assert\NotBlank]
    #[Assert\Length(exactly: 11)]
    private string $cpf = '';

    #[ORM\Column(type: Types::STRING, length: 30)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    private string $phone = '';

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $qualification = null;

    #[ORM\ManyToOne(targetEntity: TransportOperator::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?TransportOperator $operator = null;

    #[ORM\Column(type: Types::STRING, length: 40)]
    private string $status = 'Ativo';

    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 50)]
    private string $username = '';

    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private string $email = '';

    private ?string $plainPassword = null;

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): void
    {
        $this->user = $user;

        if (null !== $user) {
            $user->setFullName($this->fullName);
            $user->setIsActive($this->isActive);
            $this->username = $user->getUsername();
            $this->email = $user->getEmail() ?? '';
        }
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function setFullName(string $fullName): void
    {
        $this->fullName = trim($fullName);

        if (null !== $this->user) {
            $this->user->setFullName($this->fullName);
        }
    }

    public function getUsername(): string
    {
        return null !== $this->user ? $this->user->getUsername() : $this->username;
    }

    public function setUsername(string $username): void
    {
        $this->username = mb_strtolower(trim($username));

        if (null !== $this->user) {
            $this->user->setUsername($this->username);
        }
    }

    public function getEmail(): string
    {
        return null !== $this->user ? (string) $this->user->getEmail() : $this->email;
    }

    public function setEmail(string $email): void
    {
        $this->email = mb_strtolower(trim($email));

        if (null !== $this->user) {
            $this->user->setEmail($this->email);
        }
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

    public function getCpf(): string
    {
        return $this->cpf;
    }

    public function setCpf(string $cpf): void
    {
        $this->cpf = preg_replace('/\D+/', '', $cpf) ?? '';
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    public function setPhone(string $phone): void
    {
        $this->phone = trim($phone);
    }

    public function getQualification(): ?string
    {
        return $this->qualification;
    }

    public function setQualification(?string $qualification): void
    {
        $this->qualification = null !== $qualification && '' !== trim($qualification)
            ? trim($qualification)
            : null;
    }

    public function getOperator(): ?TransportOperator
    {
        return $this->operator;
    }

    public function setOperator(?TransportOperator $operator): void
    {
        $this->operator = $operator;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->setIsActive('Ativo' === $status);
    }

    public function setIsActive(bool $isActive): void
    {
        parent::setIsActive($isActive);
        $this->status = $isActive ? 'Ativo' : 'Inativo';

        if (null !== $this->user) {
            $this->user->setIsActive($isActive);
        }
    }
}
