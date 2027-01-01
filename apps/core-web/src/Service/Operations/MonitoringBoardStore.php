<?php

namespace App\Service\Operations;

use App\Entity\Operations\MonitoringBoard;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Validates, stores, duplicates, and resolves MonitoringBoard configurations.
 */
final class MonitoringBoardStore
{
    public const MIN_REFRESH_SECONDS = 15;
    public const MAX_REFRESH_SECONDS = 300;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DashboardCatalog $catalog,
    ) {
    }

    /**
     * @return list<MonitoringBoard>
     */
    public function listBoards(?string $modality = null, string $search = ''): array
    {
        $qb = $this->entityManager->getRepository(MonitoringBoard::class)->createQueryBuilder('b')
            ->orderBy('b.modality', 'ASC')
            ->addOrderBy('b.name', 'ASC');

        if (null !== $modality && '' !== $modality) {
            $qb->andWhere('b.modality = :modality')->setParameter('modality', $modality);
        }

        $term = mb_strtolower(trim($search));
        if ('' !== $term) {
            $qb->andWhere('LOWER(b.name) LIKE :term OR LOWER(b.slug) LIKE :term OR LOWER(COALESCE(b.scopeLabel, \'\')) LIKE :term')
                ->setParameter('term', '%'.$term.'%');
        }

        return $qb->getQuery()->getResult();
    }

    public function findActiveTvPanel(?int $id = null): ?MonitoringBoard
    {
        $repo = $this->entityManager->getRepository(MonitoringBoard::class);
        if (null !== $id) {
            return $repo->findOneBy([
                'id' => $id,
                'modality' => MonitoringBoard::MODALITY_TV_PANEL,
                'isActive' => true,
            ]);
        }

        return $repo->findOneBy(
            ['modality' => MonitoringBoard::MODALITY_TV_PANEL, 'isActive' => true],
            ['id' => 'ASC'],
        );
    }

    public function findActiveHealthTvPanel(?int $id = null): ?MonitoringBoard
    {
        $repo = $this->entityManager->getRepository(MonitoringBoard::class);
        if (null !== $id) {
            return $repo->findOneBy([
                'id' => $id,
                'modality' => MonitoringBoard::MODALITY_TV_PANEL,
                'scopeType' => MonitoringBoard::SCOPE_HEALTH,
                'isActive' => true,
            ]);
        }

        return $repo->findOneBy(
            [
                'modality' => MonitoringBoard::MODALITY_TV_PANEL,
                'scopeType' => MonitoringBoard::SCOPE_HEALTH,
                'isActive' => true,
            ],
            ['id' => 'ASC'],
        );
    }

    /**
     * @return list<array{widgetId: string, title: string, span: int, position: int, scopeFilter: string}>
     */
    public function defaultHealthTvLayout(): array
    {
        $defaults = [
            'fleet_operational_vehicles',
            'fleet_vehicles_in_use',
            'fleet_vehicles_unavailable',
            'drivers_active',
            'drivers_online',
            'operational_sessions_active',
            'operational_sessions_completed',
            'checklists_open_returns',
            'health_sanitary_transports',
            'health_sanitary_transports_urgent',
        ];

        $definitions = $this->catalog->definitionsForModality(MonitoringBoard::MODALITY_TV_PANEL);
        $items = [];
        $position = 1;
        foreach ($defaults as $widgetId) {
            if (!isset($definitions[$widgetId])) {
                continue;
            }
            $items[] = [
                'widgetId' => $widgetId,
                'title' => (string) $definitions[$widgetId]['title'],
                'span' => (int) ($definitions[$widgetId]['defaultSpan'] ?? 1),
                'position' => $position++,
                'scopeFilter' => '',
            ];
        }

        return $items;
    }

    public function findActiveDashboard(): ?MonitoringBoard
    {
        return $this->entityManager->getRepository(MonitoringBoard::class)->findOneBy(
            ['modality' => MonitoringBoard::MODALITY_DASHBOARD, 'isActive' => true],
            ['id' => 'ASC'],
        );
    }

    /**
     * @return list<array{widgetId: string, title: string, span: int, position: int, scopeFilter: string}>
     */
    public function defaultLayout(string $modality): array
    {
        $defaults = MonitoringBoard::MODALITY_DASHBOARD === $modality
            ? ['internal_users_total', 'notices_total', 'fleet_operational_vehicles', 'drivers_online', 'checklists_open_returns', 'sync_events_accepted']
            : ['fleet_operational_vehicles', 'drivers_online', 'checklists_open_returns', 'drivers_active', 'education_transport_requests', 'health_sanitary_transports'];

        $definitions = $this->catalog->definitionsForModality($modality);
        $items = [];
        $position = 1;
        foreach ($defaults as $widgetId) {
            if (!isset($definitions[$widgetId])) {
                continue;
            }
            $items[] = [
                'widgetId' => $widgetId,
                'title' => (string) $definitions[$widgetId]['title'],
                'span' => (int) ($definitions[$widgetId]['defaultSpan'] ?? 1),
                'position' => $position++,
                'scopeFilter' => '',
            ];
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public function validateAndNormalize(array $input, ?MonitoringBoard $existing = null): array
    {
        $errors = [];

        $name = trim((string) ($input['name'] ?? ''));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            $errors['name'] = 'Informe um nome com 3 a 120 caracteres.';
        }

        $rawSlug = mb_strtolower(trim((string) ($input['slug'] ?? '')));
        if ('' === $rawSlug && '' !== $name) {
            $rawSlug = $this->slugify($name);
        }
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $rawSlug) || mb_strlen($rawSlug) < 3 || mb_strlen($rawSlug) > 80) {
            $errors['slug'] = 'Informe um identificador URL valido (letras minusculas, numeros e hifens, 3 a 80 caracteres).';
        } else {
            $conflict = $this->entityManager->getRepository(MonitoringBoard::class)->findOneBy(['slug' => $rawSlug]);
            if ($conflict instanceof MonitoringBoard && $conflict->getId() !== $existing?->getId()) {
                $errors['slug'] = 'Ja existe um painel com este identificador.';
            }
        }

        $description = trim((string) ($input['description'] ?? ''));
        if (mb_strlen($description) > 255) {
            $errors['description'] = 'A descricao deve ter no maximo 255 caracteres.';
        }

        $modality = trim((string) ($input['modality'] ?? MonitoringBoard::MODALITY_TV_PANEL));
        if (!in_array($modality, [MonitoringBoard::MODALITY_TV_PANEL, MonitoringBoard::MODALITY_DASHBOARD], true)) {
            $errors['modality'] = 'Selecione uma modalidade valida.';
        }

        $scopeType = trim((string) ($input['scopeType'] ?? MonitoringBoard::SCOPE_MUNICIPAL));
        if (!in_array($scopeType, [MonitoringBoard::SCOPE_MUNICIPAL, MonitoringBoard::SCOPE_HEALTH, MonitoringBoard::SCOPE_OPERATOR, MonitoringBoard::SCOPE_UNIT], true)) {
            $errors['scopeType'] = 'Selecione um escopo valido.';
        }

        $scopeLabel = trim((string) ($input['scopeLabel'] ?? ''));
        if (mb_strlen($scopeLabel) > 120) {
            $errors['scopeLabel'] = 'A identificacao do escopo deve ter no maximo 120 caracteres.';
        }

        $theme = trim((string) ($input['theme'] ?? MonitoringBoard::THEME_LIGHT));
        if (!in_array($theme, [MonitoringBoard::THEME_LIGHT, MonitoringBoard::THEME_DARK], true)) {
            $errors['theme'] = 'Tema invalido.';
        }

        $refreshRaw = $input['refreshSeconds'] ?? 30;
        $refreshSeconds = filter_var($refreshRaw, FILTER_VALIDATE_INT);
        if (false === $refreshSeconds || $refreshSeconds < self::MIN_REFRESH_SECONDS || $refreshSeconds > self::MAX_REFRESH_SECONDS) {
            $errors['refreshSeconds'] = sprintf(
                'Informe o intervalo de atualizacao entre %d e %d segundos.',
                self::MIN_REFRESH_SECONDS,
                self::MAX_REFRESH_SECONDS,
            );
        }

        $isActive = !isset($input['isActive']) || in_array((string) $input['isActive'], ['1', 'true', 'on'], true);

        [$layout, $layoutError] = $this->parseWidgets($input['widgets'] ?? [], $modality);
        if (null !== $layoutError) {
            $errors['widgets'] = $layoutError;
        }

        return [[
            'name' => $name,
            'slug' => $rawSlug,
            'description' => '' !== $description ? $description : null,
            'modality' => $modality,
            'scopeType' => $scopeType,
            'scopeLabel' => '' !== $scopeLabel ? $scopeLabel : null,
            'theme' => $theme,
            'refreshSeconds' => false === $refreshSeconds ? 30 : $refreshSeconds,
            'isActive' => $isActive,
            'layoutConfig' => $layout,
        ], $errors];
    }

    public function duplicate(MonitoringBoard $source, string $actor): MonitoringBoard
    {
        $copy = new MonitoringBoard();
        $copy->setName(mb_substr($source->getName().' (Copia)', 0, 120));
        $copy->setSlug($this->uniqueSlug($source->getSlug().'-copia'));
        $copy->setDescription($source->getDescription());
        $copy->setModality($source->getModality());
        $copy->setScopeType($source->getScopeType());
        $copy->setScopeLabel($source->getScopeLabel());
        $copy->setTheme($source->getTheme());
        $copy->setRefreshSeconds($source->getRefreshSeconds());
        $copy->setLayoutConfig($source->getLayoutConfig());
        $copy->setIsActive(false);
        $copy->setCreatedBy($actor);
        $copy->setUpdatedBy($actor);

        $this->entityManager->persist($copy);
        $this->entityManager->flush();

        return $copy;
    }

    private function uniqueSlug(string $base): string
    {
        $candidate = mb_substr($base, 0, 72);
        $repo = $this->entityManager->getRepository(MonitoringBoard::class);
        if (null === $repo->findOneBy(['slug' => $candidate])) {
            return $candidate;
        }

        for ($i = 2; $i <= 99; ++$i) {
            $numbered = mb_substr($candidate, 0, 72).'-'.$i;
            if (null === $repo->findOneBy(['slug' => $numbered])) {
                return $numbered;
            }
        }

        return mb_substr($candidate, 0, 64).'-'.bin2hex(random_bytes(3));
    }

    private function slugify(string $value): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        $slug = mb_strtolower(false !== $ascii ? $ascii : $value);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';

        return trim($slug, '-');
    }

    /**
     * @param mixed $rawWidgets
     *
     * @return array{0: list<array{widgetId: string, title: string, span: int, position: int, scopeFilter: string}>, 1: ?string}
     */
    private function parseWidgets(mixed $rawWidgets, string $modality): array
    {
        if (!is_array($rawWidgets)) {
            return [[], 'Selecione ao menos um indicador valido.'];
        }

        $items = [];
        foreach ($rawWidgets as $entry) {
            if (!is_array($entry)) {
                return [[], 'Configuracao de indicadores invalida.'];
            }
            $enabled = !array_key_exists('enabled', $entry) || in_array((string) $entry['enabled'], ['1', 'true', 'on'], true);
            if (!$enabled) {
                continue;
            }
            $widgetId = trim((string) ($entry['widgetId'] ?? ''));
            if (!$this->catalog->supports($widgetId, $modality)) {
                return [[], sprintf('O indicador "%s" e invalido para a modalidade selecionada.', $widgetId)];
            }
            $span = filter_var($entry['span'] ?? 1, FILTER_VALIDATE_INT);
            if (false === $span || $span < 1 || $span > 4) {
                return [[], 'A largura (span) de cada card deve ficar entre 1 e 4 colunas.'];
            }
            $position = filter_var($entry['position'] ?? (count($items) + 1), FILTER_VALIDATE_INT);
            if (false === $position || $position < 1 || $position > 100) {
                return [[], 'A posicao dos cards deve ser um numero inteiro positivo.'];
            }
            $title = trim((string) ($entry['title'] ?? ''));
            if (mb_strlen($title) > 80) {
                return [[], 'O titulo personalizado do card deve ter no maximo 80 caracteres.'];
            }
            $scopeFilter = trim((string) ($entry['scopeFilter'] ?? ''));
            if (mb_strlen($scopeFilter) > 80) {
                return [[], 'O filtro de escopo do card deve ter no maximo 80 caracteres.'];
            }

            $items[] = [
                'widgetId' => $widgetId,
                'title' => $title,
                'span' => $span,
                'position' => $position,
                'scopeFilter' => $scopeFilter,
            ];
        }

        if ([] === $items) {
            return [[], 'Selecione pelo menos um indicador para o layout.'];
        }

        usort($items, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return [$items, null];
    }
}
