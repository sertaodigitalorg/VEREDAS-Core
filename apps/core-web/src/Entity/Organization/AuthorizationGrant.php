<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Entity\Organization;

use App\Entity\User;
use App\Repository\AuthorizationGrantRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AuthorizationGrantRepository::class)]
#[ORM\Table(name: 'organization_authorization_grant')]
#[ORM\Index(name: 'idx_org_grant_subject_scope', columns: ['subject_id', 'organization_id', 'action', 'module', 'resource'])]
class AuthorizationGrant
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'subject_id', nullable: false)]
    private User $subject;

    #[ORM\ManyToOne(targetEntity: Organization::class)]
    #[ORM\JoinColumn(name: 'organization_id', nullable: false)]
    private Organization $organization;

    #[ORM\Column(type: Types::STRING, length: 50)]
    private string $action;

    #[ORM\Column(type: Types::STRING, length: 50)]
    private string $module;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $resource;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'granted_by_id', nullable: false)]
    private User $grantedBy;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $validFrom;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validUntil;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'revoked_by_id', nullable: true)]
    private ?User $revokedBy = null;

    public function __construct(
        User $subject,
        Organization $organization,
        string $action,
        string $module,
        string $resource,
        User $grantedBy,
        ?\DateTimeImmutable $validFrom = null,
        ?\DateTimeImmutable $validUntil = null,
    ) {
        $validFrom ??= new \DateTimeImmutable();
        if (null !== $validUntil && $validUntil <= $validFrom) {
            throw new \DomainException('A vigência da concessão deve encerrar depois do início.');
        }

        $this->subject = $subject;
        $this->organization = $organization;
        $this->action = self::normalize($action, 50, 'Ação');
        $this->module = self::normalize($module, 50, 'Módulo');
        $this->resource = self::normalize($resource, 80, 'Recurso');
        $this->grantedBy = $grantedBy;
        $this->validFrom = $validFrom;
        $this->validUntil = $validUntil;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSubject(): User
    {
        return $this->subject;
    }

    public function getOrganization(): Organization
    {
        return $this->organization;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getModule(): string
    {
        return $this->module;
    }

    public function getResource(): string
    {
        return $this->resource;
    }

    public function isActiveAt(\DateTimeImmutable $at): bool
    {
        return $this->validFrom <= $at
            && (null === $this->validUntil || $this->validUntil > $at)
            && (null === $this->revokedAt || $this->revokedAt > $at);
    }

    public function revoke(User $author, ?\DateTimeImmutable $at = null): void
    {
        $at ??= new \DateTimeImmutable();
        if (null !== $this->revokedAt && $this->revokedAt <= $at) {
            throw new \DomainException('Concessão já revogada.');
        }
        $this->revokedAt = $at;
        $this->revokedBy = $author;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    private static function normalize(string $value, int $maximum, string $field): string
    {
        $value = mb_strtolower(trim($value));
        if ('' === $value || mb_strlen($value) > $maximum) {
            throw new \DomainException($field.' da concessão inválido.');
        }

        return $value;
    }
}
