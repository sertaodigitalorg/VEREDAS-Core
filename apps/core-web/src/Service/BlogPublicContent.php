<?php

namespace App\Service;

use App\Entity\PublicContentRevision;
use Doctrine\ORM\EntityManagerInterface;

final class BlogPublicContent
{
    public const PAGE = 'blog';
    public const LOCALE = 'pt_BR';
    public const FIELDS = [
        'eyebrow' => ['Identificação', 80, 'Mural do Core'],
        'title' => ['Título', 140, 'Comunicados e atualizações'],
        'description' => ['Descrição', 1000, 'Acompanhe notícias operacionais, avisos internos e publicações recentes do VEREDAS Core.'],
        'quickTitle' => ['Título do primeiro cartão', 100, 'Leitura rápida'],
        'quickText' => ['Texto do primeiro cartão', 2000, 'O mural concentra avisos internos do Core Web e pode ser reutilizado como canal de comunicação com equipes operacionais.'],
        'aboutTitle' => ['Título do segundo cartão', 100, 'Sobre o Core Web'],
        'aboutText' => ['Texto do segundo cartão', 2000, "O VEREDAS Core é a camada operacional central da mobilidade municipal, reunindo avisos internos, acesso administrativo e sincronização com os nós Edge.\n\nPara mais detalhes, consulte a documentação local de arquitetura e sincronização do VEREDAS no repositório."],
    ];

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** @return array<string, string> */
    public function resolve(string $locale): array
    {
        $defaults = array_map(static fn (array $field): string => $field[2], self::FIELDS);
        $revision = $this->entityManager->getRepository(PublicContentRevision::class)->findOneBy(
            ['pageKey' => self::PAGE, 'locale' => $locale],
            ['id' => 'DESC'],
        );

        return array_replace($defaults, $revision?->getContent() ?? []);
    }

    /** @return list<PublicContentRevision> */
    public function history(): array
    {
        return $this->entityManager->getRepository(PublicContentRevision::class)->findBy(
            ['pageKey' => self::PAGE, 'locale' => self::LOCALE],
            ['id' => 'DESC'],
            10,
        );
    }

    /** @param array<string, string>|null $content */
    public function record(?array $content, string $author): void
    {
        $this->entityManager->persist(new PublicContentRevision(self::PAGE, self::LOCALE, $content, $author));
        $this->entityManager->flush();
    }
}
