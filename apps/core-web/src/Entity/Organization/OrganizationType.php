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

use App\Repository\OrganizationTypeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: OrganizationTypeRepository::class)]
#[ORM\Table(name: 'organization_type')]
#[ORM\UniqueConstraint(name: 'uniq_organization_type_code', columns: ['code'])]
class OrganizationType
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 50)]
    private string $code;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $name;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $active = true;

    public function __construct(string $code, string $name)
    {
        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeText($name);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    private static function normalizeCode(string $code): string
    {
        $code = mb_strtolower(trim($code));
        if ('' === $code || 50 < mb_strlen($code) || !preg_match('/^[a-z0-9_.-]+$/', $code)) {
            throw new \DomainException('Código de tipo organizacional inválido.');
        }

        return $code;
    }

    private static function normalizeText(string $text): string
    {
        $text = trim($text);
        if ('' === $text || 120 < mb_strlen($text)) {
            throw new \DomainException('Nome de tipo organizacional inválido.');
        }

        return $text;
    }
}
