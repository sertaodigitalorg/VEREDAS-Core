<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Index(columns: ['page_key', 'locale', 'id'], name: 'public_content_page_locale_revision')]
final class PublicContentRevision
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64)]
    private string $pageKey;

    #[ORM\Column(length: 16)]
    private string $locale;

    /** @var array<string, string>|null */
    #[ORM\Column(nullable: true)]
    private ?array $content;

    #[ORM\Column(length: 50)]
    private string $author;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @param array<string, string>|null $content */
    public function __construct(string $pageKey, string $locale, ?array $content, string $author)
    {
        $this->pageKey = $pageKey;
        $this->locale = $locale;
        $this->content = $content;
        $this->author = $author;
        $this->createdAt = new \DateTimeImmutable();
    }

    /** @return array<string, string>|null */
    public function getContent(): ?array
    {
        return $this->content;
    }

    public function getAuthor(): string
    {
        return $this->author;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
