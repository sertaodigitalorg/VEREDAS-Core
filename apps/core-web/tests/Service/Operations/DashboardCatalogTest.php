<?php

namespace App\Tests\Service\Operations;

use App\Entity\Operations\MonitoringBoard;
use App\Service\Operations\DashboardCatalog;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class DashboardCatalogTest extends TestCase
{
    public function testSupportsExtensionWidgetsMultipleInstancesAndSafeFallback(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $catalog = new DashboardCatalog($entityManager, [
            'custom_sla_indicator' => [
                'version' => 1,
                'title' => 'SLA de atendimento',
                'description' => 'Indicador estendido de teste.',
                'category' => 'Extensao',
                'modalities' => [MonitoringBoard::MODALITY_TV_PANEL],
                'defaultSpan' => 2,
                'privacySafe' => true,
                'resolver' => static fn (EntityManagerInterface $em, array $instance): string => '98%',
            ],
        ]);

        self::assertTrue($catalog->supports('custom_sla_indicator', MonitoringBoard::MODALITY_TV_PANEL));
        self::assertFalse($catalog->supports('custom_sla_indicator', MonitoringBoard::MODALITY_DASHBOARD));
        self::assertFalse($catalog->supports('internal_users_total', MonitoringBoard::MODALITY_TV_PANEL));

        $resolved = $catalog->resolveLayout(MonitoringBoard::MODALITY_TV_PANEL, [
            ['widgetId' => 'custom_sla_indicator', 'title' => 'SLA Norte', 'span' => 2, 'position' => 2, 'scopeFilter' => 'Norte'],
            ['widgetId' => 'custom_sla_indicator', 'title' => 'SLA Sul', 'span' => 1, 'position' => 1, 'scopeFilter' => 'Sul'],
            ['widgetId' => 'widget_inexistente', 'title' => 'Antigo', 'span' => 1, 'position' => 3],
        ]);

        self::assertCount(3, $resolved);
        self::assertSame('SLA Sul', $resolved[0]['title']);
        self::assertSame('98%', $resolved[0]['value']);
        self::assertTrue($resolved[0]['available']);
        self::assertSame('SLA Norte', $resolved[1]['title']);
        self::assertSame(2, $resolved[1]['span']);
        self::assertFalse($resolved[2]['available']);
        self::assertSame('—', $resolved[2]['value']);
    }
}
