<?php

namespace App\Entity\Health;

use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Registers a travel companion for a sanitary transport trip.
 * Being registered as a companion does NOT grant portal viewing access.
 */
#[ORM\Entity]
#[ORM\Table(name: 'health_sanitary_transport_companion')]
#[ORM\Index(name: 'idx_hst_companion_transport', columns: ['sanitary_transport_id'])]
#[ORM\Index(name: 'idx_hst_companion_registered_by', columns: ['registered_by_id'])]
class SanitaryTransportCompanion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SanitaryTransport::class)]
    #[ORM\JoinColumn(name: 'sanitary_transport_id', nullable: false, onDelete: 'CASCADE')]
    private SanitaryTransport $transport;

    #[ORM\Column(name: 'full_name', type: Types::STRING, length: 160)]
    private string $fullName;

    #[ORM\Column(name: 'document_number', type: Types::STRING, length: 80, nullable: true)]
    private ?string $documentNumber = null;

    #[ORM\Column(name: 'relationship_declared', type: Types::STRING, length: 60)]
    private string $relationshipDeclared;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $notes = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'registered_by_id', nullable: false)]
    private User $registeredBy;

    #[ORM\Column(name: 'is_active', type: Types::BOOLEAN)]
    private bool $isActive = true;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        SanitaryTransport $transport,
        string $fullName,
        string $relationshipDeclared,
        User $registeredBy,
        ?string $documentNumber = null,
        ?string $notes = null,
        ?\DateTimeImmutable $createdAt = null,
    ) {
        $fullName = trim($fullName);
        $relationshipDeclared = trim($relationshipDeclared);
        if ('' === $fullName || '' === $relationshipDeclared) {
            throw new \DomainException('Nome e vinculo declarado do acompanhante sao obrigatorios.');
        }

        $this->transport = $transport;
        $this->fullName = mb_substr($fullName, 0, 160);
        $this->relationshipDeclared = mb_substr($relationshipDeclared, 0, 60);
        $this->registeredBy = $registeredBy;
        $this->documentNumber = null !== $documentNumber && '' !== trim($documentNumber) ? mb_substr(trim($documentNumber), 0, 80) : null;
        $this->notes = null !== $notes && '' !== trim($notes) ? mb_substr(trim($notes), 0, 255) : null;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTransport(): SanitaryTransport
    {
        return $this->transport;
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function getDocumentNumber(): ?string
    {
        return $this->documentNumber;
    }

    public function getRelationshipDeclared(): string
    {
        return $this->relationshipDeclared;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getRegisteredBy(): User
    {
        return $this->registeredBy;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
