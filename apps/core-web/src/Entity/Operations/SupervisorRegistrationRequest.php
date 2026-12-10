<?php

namespace App\Entity\Operations;

use App\Entity\Education\AbstractEducationEntity;
use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'operations_supervisor_registration')]
class SupervisorRegistrationRequest extends AbstractEducationEntity
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $managerRequest = false;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $jobTitle = null;

    public function getJobTitle(): ?string
    {
        return $this->jobTitle;
    }

    public function setJobTitle(string $jobTitle): void
    {
        $this->jobTitle = $jobTitle;
    }

    public function isManagerRequest(): bool
    {
        return $this->managerRequest;
    }

    public function setManagerRequest(bool $managerRequest): void
    {
        $this->managerRequest = $managerRequest;
    }

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $fullName = '';

    #[ORM\Column(type: Types::STRING, length: 11)]
    private string $cpf = '';

    #[ORM\Column(type: Types::STRING, length: 30)]
    private string $phone = '';

    #[ORM\Column(type: Types::STRING, length: 50)]
    private string $username = '';

    #[ORM\Column(type: Types::STRING, length: 180)]
    private string $email = '';

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $passwordHash = null;

    #[ORM\Column(type: Types::STRING, length: 20)]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $reviewedBy = null;

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function setFullName(string $fullName): void
    {
        $this->fullName = trim($fullName);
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

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): void
    {
        $this->username = mb_strtolower(trim($username));
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): void
    {
        $this->email = mb_strtolower(trim($email));
    }

    public function getPasswordHash(): ?string
    {
        return $this->passwordHash;
    }

    public function setPasswordHash(?string $passwordHash): void
    {
        $this->passwordHash = $passwordHash;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function review(string $status, User $reviewedBy): void
    {
        if (!in_array($status, [self::STATUS_APPROVED, self::STATUS_REJECTED], true)) {
            throw new \InvalidArgumentException('Status de revisao invalido.');
        }

        $this->status = $status;
        $this->reviewedAt = new \DateTimeImmutable();
        $this->reviewedBy = $reviewedBy;
        $this->passwordHash = null;
        $this->touch();
    }

    public function getReviewedAt(): ?\DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    public function getReviewedBy(): ?User
    {
        return $this->reviewedBy;
    }
}
