<?php

namespace App\Service;

use App\Entity\PublicContentRevision;
use Doctrine\ORM\EntityManagerInterface;

final class PublicContentStore
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** @param array<string, string> $defaults
     *  @return array<string, string>
     */
    public function resolve(string $page, string $locale, array $defaults): array
    {
        $revision = $this->entityManager->getRepository(PublicContentRevision::class)->findOneBy(
            ['pageKey' => $page, 'locale' => $locale], ['id' => 'DESC'],
        );

        return array_replace($defaults, $revision?->getContent() ?? []);
    }

    /** @return list<PublicContentRevision> */
    public function history(string $page, string $locale): array
    {
        return $this->entityManager->getRepository(PublicContentRevision::class)->findBy(
            ['pageKey' => $page, 'locale' => $locale], ['id' => 'DESC'], 10,
        );
    }

    /** @param array<string, string>|null $values */
    public function record(string $page, string $locale, ?array $values, string $author): void
    {
        $this->entityManager->persist(new PublicContentRevision($page, $locale, $values, $author));
        $this->entityManager->flush();
    }
}
