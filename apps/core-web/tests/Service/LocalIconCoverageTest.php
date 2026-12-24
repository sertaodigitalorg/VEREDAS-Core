<?php

namespace App\Tests\Service;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class LocalIconCoverageTest extends TestCase
{
    public function testEveryTablerIconUsedByTwigOrPhpIsAvailableLocally(): void
    {
        $projectDir = dirname(__DIR__, 2);
        $templates = (new Finder())->files()->in([$projectDir.'/templates', $projectDir.'/src'])->name(['*.twig', '*.php']);
        $icons = [];

        foreach ($templates as $template) {
            preg_match_all('/tabler:([a-z0-9-]+)/', $template->getContents(), $matches);
            $icons = [...$icons, ...$matches[1]];
        }

        $aliases = ['save-changes' => 'device-floppy'];
        $missing = [];
        foreach (array_unique($icons) as $icon) {
            $file = $projectDir.'/assets/icons/tabler/'.($aliases[$icon] ?? $icon).'.svg';
            if (!is_file($file)) {
                $missing[] = $icon;
            }
        }

        sort($missing);
        self::assertSame([], $missing, 'Ícones Tabler sem ativo local: '.implode(', ', $missing));
    }
}
