<?php

namespace App\Service\Operations;

use App\Entity\Education\TransportRequest;
use App\Entity\Health\SanitaryTransport;
use App\Entity\Operations\Driver;
use App\Entity\Operations\DriverSession;
use App\Entity\Operations\DriverVehicleChecklist;
use App\Entity\Operations\MonitoringBoard;
use App\Entity\Operations\Supervisor;
use App\Entity\Operations\Vehicle;
use App\Entity\Post;
use App\Entity\SyncEvent;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Shared extensible registry of operational indicators for dashboards and TV panels.
 * All widgets emit strictly aggregated counts with zero PII or precise coordinates.
 */
final class DashboardCatalog
{
    public const SCHEMA_VERSION = 1;

    /**
     * @var array<string, array{
     *   version: int,
     *   title: string,
     *   description: string,
     *   category: string,
     *   modalities: list<string>,
     *   defaultSpan: int,
     *   privacySafe: bool
     * }>
     */
    private const BUILTIN_WIDGETS = [
        'fleet_active_vehicles' => [
            'version' => 1,
            'title' => 'Veiculos cadastrados',
            'description' => 'Total de veiculos ativos na frota municipal.',
            'category' => 'Frota',
            'modalities' => [MonitoringBoard::MODALITY_DASHBOARD, MonitoringBoard::MODALITY_TV_PANEL],
            'defaultSpan' => 1,
            'privacySafe' => true,
        ],
        'fleet_operational_vehicles' => [
            'version' => 1,
            'title' => 'Veiculos em operacao',
            'description' => 'Veiculos ativos liberados com status operacional Ativo.',
            'category' => 'Frota',
            'modalities' => [MonitoringBoard::MODALITY_DASHBOARD, MonitoringBoard::MODALITY_TV_PANEL],
            'defaultSpan' => 1,
            'privacySafe' => true,
        ],
        'drivers_active' => [
            'version' => 1,
            'title' => 'Motoristas ativos',
            'description' => 'Cadastros de motoristas aprovados e ativos.',
            'category' => 'Operacao',
            'modalities' => [MonitoringBoard::MODALITY_DASHBOARD, MonitoringBoard::MODALITY_TV_PANEL],
            'defaultSpan' => 1,
            'privacySafe' => true,
        ],
        'drivers_online' => [
            'version' => 1,
            'title' => 'Motoristas online',
            'description' => 'Sessoes de motorista com atividade nos ultimos dois minutos.',
            'category' => 'Operacao',
            'modalities' => [MonitoringBoard::MODALITY_DASHBOARD, MonitoringBoard::MODALITY_TV_PANEL],
            'defaultSpan' => 1,
            'privacySafe' => true,
        ],
        'checklists_open_returns' => [
            'version' => 1,
            'title' => 'Retornos pendentes',
            'description' => 'Checklists de saida sem devolucao registrada.',
            'category' => 'Operacao',
            'modalities' => [MonitoringBoard::MODALITY_DASHBOARD, MonitoringBoard::MODALITY_TV_PANEL],
            'defaultSpan' => 1,
            'privacySafe' => true,
        ],
        'supervisors_active' => [
            'version' => 1,
            'title' => 'Supervisores ativos',
            'description' => 'Supervisores habilitados no monitoramento operacional.',
            'category' => 'Gestao',
            'modalities' => [MonitoringBoard::MODALITY_DASHBOARD, MonitoringBoard::MODALITY_TV_PANEL],
            'defaultSpan' => 1,
            'privacySafe' => true,
        ],
        'education_transport_requests' => [
            'version' => 1,
            'title' => 'Solicitacoes transporte escolar',
            'description' => 'Pedidos de transporte escolar ativos no modulo Educacao.',
            'category' => 'Educacao',
            'modalities' => [MonitoringBoard::MODALITY_DASHBOARD, MonitoringBoard::MODALITY_TV_PANEL],
            'defaultSpan' => 1,
            'privacySafe' => true,
        ],
        'health_sanitary_transports' => [
            'version' => 1,
            'title' => 'Transportes sanitarios',
            'description' => 'Registros ativos de transporte sanitario no modulo Saude.',
            'category' => 'Saude',
            'modalities' => [MonitoringBoard::MODALITY_DASHBOARD, MonitoringBoard::MODALITY_TV_PANEL],
            'defaultSpan' => 1,
            'privacySafe' => true,
        ],
        'sync_events_accepted' => [
            'version' => 1,
            'title' => 'Eventos Edge aceitos',
            'description' => 'Eventos de sincronizacao validados e persistidos no Core.',
            'category' => 'Integracao',
            'modalities' => [MonitoringBoard::MODALITY_DASHBOARD, MonitoringBoard::MODALITY_TV_PANEL],
            'defaultSpan' => 1,
            'privacySafe' => true,
        ],
        'internal_users_total' => [
            'version' => 1,
            'title' => 'Usuarios internos',
            'description' => 'Perfis administrativos e operacionais com acesso ao Core.',
            'category' => 'Governanca',
            'modalities' => [MonitoringBoard::MODALITY_DASHBOARD],
            'defaultSpan' => 1,
            'privacySafe' => true,
        ],
        'notices_total' => [
            'version' => 1,
            'title' => 'Comunicados registrados',
            'description' => 'Total de registros de comunicados no Core.',
            'category' => 'Comunicacao',
            'modalities' => [MonitoringBoard::MODALITY_DASHBOARD],
            'defaultSpan' => 1,
            'privacySafe' => true,
        ],
    ];

    /**
     * @param array<string, array{
     *   version: int,
     *   title: string,
     *   description: string,
     *   category: string,
     *   modalities: list<string>,
     *   defaultSpan: int,
     *   privacySafe: bool,
     *   resolver?: callable(EntityManagerInterface, array<string, mixed>): int|string
     * }> $extensions
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly array $extensions = [],
    ) {
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function allDefinitions(): array
    {
        return array_replace(self::BUILTIN_WIDGETS, $this->extensions);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitionsForModality(string $modality): array
    {
        return array_filter(
            $this->allDefinitions(),
            static fn (array $def): bool => in_array($modality, $def['modalities'] ?? [], true),
        );
    }

    public function supports(string $widgetId, string $modality): bool
    {
        $definitions = $this->allDefinitions();

        return isset($definitions[$widgetId])
            && in_array($modality, $definitions[$widgetId]['modalities'] ?? [], true);
    }

    /**
     * @param list<array{widgetId: string, title?: string, span?: int, position?: int, scopeFilter?: string}> $layoutConfig
     *
     * @return list<array{
     *   widgetId: string,
     *   title: string,
     *   description: string,
     *   category: string,
     *   span: int,
     *   position: int,
     *   scopeFilter: string,
     *   value: int|string,
     *   available: bool
     * }>
     */
    public function resolveLayout(string $modality, array $layoutConfig, string $scopeType = MonitoringBoard::SCOPE_MUNICIPAL): array
    {
        $definitions = $this->allDefinitions();
        usort(
            $layoutConfig,
            static fn (array $a, array $b): int => ((int) ($a['position'] ?? 0)) <=> ((int) ($b['position'] ?? 0)),
        );

        $resolved = [];
        $fallbackPos = 1;
        foreach ($layoutConfig as $item) {
            $widgetId = (string) ($item['widgetId'] ?? '');
            $span = max(1, min(4, (int) ($item['span'] ?? 1)));
            $position = max(1, (int) ($item['position'] ?? $fallbackPos));
            $scopeFilter = trim((string) ($item['scopeFilter'] ?? ''));
            ++$fallbackPos;

            if (!isset($definitions[$widgetId]) || !in_array($modality, $definitions[$widgetId]['modalities'] ?? [], true)) {
                $resolved[] = [
                    'widgetId' => $widgetId,
                    'title' => trim((string) ($item['title'] ?? '')) ?: 'Indicador indisponivel',
                    'description' => 'Widget ausente ou incompatível com esta modalidade.',
                    'category' => 'Sistema',
                    'span' => $span,
                    'position' => $position,
                    'scopeFilter' => $scopeFilter,
                    'value' => '—',
                    'available' => false,
                ];
                continue;
            }

            $def = $definitions[$widgetId];
            // Until organizational RBAC can resolve these scopes, never substitute municipal totals.
            $scopeAvailable = MonitoringBoard::SCOPE_MUNICIPAL === $scopeType;
            $customTitle = trim((string) ($item['title'] ?? ''));

            $resolved[] = [
                'widgetId' => $widgetId,
                'title' => '' !== $customTitle ? $customTitle : (string) $def['title'],
                'description' => $scopeAvailable ? (string) $def['description'] : 'Dados indisponíveis para este escopo.',
                'category' => (string) $def['category'],
                'span' => $span,
                'position' => $position,
                'scopeFilter' => $scopeFilter,
                'value' => $scopeAvailable ? $this->computeValue($widgetId, $def, $item) : '—',
                'available' => $scopeAvailable,
            ];
        }

        return $resolved;
    }

    /**
     * @param array<string, mixed> $def
     * @param array<string, mixed> $instance
     */
    private function computeValue(string $widgetId, array $def, array $instance): int|string
    {
        if (isset($def['resolver']) && is_callable($def['resolver'])) {
            return ($def['resolver'])($this->entityManager, $instance);
        }

        $scopeFilter = trim((string) ($instance['scopeFilter'] ?? ''));
        $now = new \DateTimeImmutable();

        return match ($widgetId) {
            'fleet_active_vehicles' => $this->countVehicles(false, $scopeFilter),
            'fleet_operational_vehicles' => $this->countVehicles(true, $scopeFilter),
            'drivers_active' => $this->countDrivers($scopeFilter),
            'drivers_online' => $this->countOnlineDrivers($now, $scopeFilter),
            'checklists_open_returns' => $this->countOpenChecklists($scopeFilter),
            'supervisors_active' => $this->countSupervisors($scopeFilter),
            'education_transport_requests' => $this->entityManager->getRepository(TransportRequest::class)->count(['isActive' => true]),
            'health_sanitary_transports' => $this->entityManager->getRepository(SanitaryTransport::class)->count(['isActive' => true]),
            'sync_events_accepted' => $this->entityManager->getRepository(SyncEvent::class)->count(['status' => 'accepted']),
            'internal_users_total' => $this->entityManager->getRepository(User::class)->count([]),
            'notices_total' => $this->entityManager->getRepository(Post::class)->count([]),
            default => '—',
        };
    }

    private function countVehicles(bool $onlyOperational, string $operatorFilter): int
    {
        $qb = $this->entityManager->getRepository(Vehicle::class)->createQueryBuilder('v')
            ->select('COUNT(v.id)')
            ->andWhere('v.isActive = :active')
            ->setParameter('active', true);

        if ($onlyOperational) {
            $qb->andWhere('v.operationalStatus = :opStatus')->setParameter('opStatus', 'Ativo');
        }
        if ('' !== $operatorFilter) {
            $qb->innerJoin('v.operator', 'op')->andWhere('LOWER(op.companyName) LIKE :opName')
                ->setParameter('opName', '%'.mb_strtolower($operatorFilter).'%');
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    private function countDrivers(string $operatorFilter): int
    {
        $qb = $this->entityManager->getRepository(Driver::class)->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->andWhere('d.isActive = :active')
            ->andWhere('d.status = :status')
            ->setParameter('active', true)
            ->setParameter('status', 'Ativo');

        if ('' !== $operatorFilter) {
            $qb->andWhere('LOWER(COALESCE(d.operator, \'\')) LIKE :opName')
                ->setParameter('opName', '%'.mb_strtolower($operatorFilter).'%');
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    private function countOnlineDrivers(\DateTimeImmutable $now, string $operatorFilter): int
    {
        $qb = $this->entityManager->getRepository(DriverSession::class)->createQueryBuilder('s')
            ->select('COUNT(DISTINCT IDENTITY(s.driver))')
            ->innerJoin('s.driver', 'd')
            ->andWhere('d.isActive = :active')
            ->andWhere('d.status = :status')
            ->andWhere('s.expiresAt > :now')
            ->andWhere('s.lastSeenAt >= :recent')
            ->setParameter('active', true)
            ->setParameter('status', 'Ativo')
            ->setParameter('now', $now)
            ->setParameter('recent', $now->modify('-2 minutes'));

        if ('' !== $operatorFilter) {
            $qb->andWhere('LOWER(COALESCE(d.operator, \'\')) LIKE :opName')
                ->setParameter('opName', '%'.mb_strtolower($operatorFilter).'%');
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    private function countOpenChecklists(string $operatorFilter): int
    {
        $qb = $this->entityManager->getRepository(DriverVehicleChecklist::class)->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->andWhere('c.returnedAt IS NULL');

        if ('' !== $operatorFilter) {
            $qb->innerJoin('c.vehicle', 'v')
                ->innerJoin('v.operator', 'op')
                ->andWhere('LOWER(op.companyName) LIKE :opName')
                ->setParameter('opName', '%'.mb_strtolower($operatorFilter).'%');
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    private function countSupervisors(string $operatorFilter): int
    {
        $qb = $this->entityManager->getRepository(Supervisor::class)->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->andWhere('s.isActive = :active')
            ->andWhere('s.status = :status')
            ->setParameter('active', true)
            ->setParameter('status', 'Ativo');

        if ('' !== $operatorFilter) {
            $qb->innerJoin('s.operator', 'op')->andWhere('LOWER(op.companyName) LIKE :opName')
                ->setParameter('opName', '%'.mb_strtolower($operatorFilter).'%');
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }
}
