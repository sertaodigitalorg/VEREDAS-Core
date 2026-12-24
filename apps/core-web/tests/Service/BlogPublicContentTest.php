<?php

namespace App\Tests\Service;

use App\Entity\PublicContentRevision;
use App\Service\BlogPublicContent;
use App\Service\PublicContentStore;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BlogPublicContentTest extends TestCase
{
    public static function revisions(): iterable
    {
        yield 'sem personalização' => [null, 'Comunicados e atualizações'];
        yield 'restauração' => [new PublicContentRevision('blog', 'pt_BR', null, 'teste'), 'Comunicados e atualizações'];
        yield 'revisão parcial' => [new PublicContentRevision('blog', 'pt_BR', ['title' => 'Mural municipal'], 'teste'), 'Mural municipal'];
    }

    #[DataProvider('revisions')]
    public function testResolvesDefaultsAndOverridesByLocale(?PublicContentRevision $revision, string $title): void
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(self::once())->method('findOneBy')
            ->with(['pageKey' => 'blog', 'locale' => 'pt_BR'], ['id' => 'DESC'])
            ->willReturn($revision);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::once())->method('getRepository')
            ->with(PublicContentRevision::class)->willReturn($repository);

        $content = (new BlogPublicContent(new PublicContentStore($manager)))->resolve('pt_BR');

        self::assertCount(7, $content);
        self::assertSame($title, $content['title']);
        self::assertSame('Leitura rápida', $content['quickTitle']);
    }

    public function testRecordsRestoreAsNewRevisionWithAuthenticatedAuthor(): void
    {
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::once())->method('persist')
            ->with(self::callback(static fn (PublicContentRevision $revision): bool =>
                null === $revision->getContent() && 'gestor-teste' === $revision->getAuthor()));
        $manager->expects(self::once())->method('flush');

        (new BlogPublicContent(new PublicContentStore($manager)))->record(null, 'gestor-teste');
    }
}
