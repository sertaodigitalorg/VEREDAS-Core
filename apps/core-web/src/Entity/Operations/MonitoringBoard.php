<?php

namespace App\Entity\Operations;

use App\Entity\Education\AbstractEducationEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Persists an independent dashboard or 16:9 TV monitoring panel configuration.
 */
#[ORM\Entity]
#[ORM\Table(name: 'operations_monitoring_board')]
#[ORM\UniqueConstraint(name: 'uniq_operations_monitoring_board_slug', columns: ['slug'])]
class MonitoringBoard extends AbstractEducationEntity
{
    public const MODALITY_TV_PANEL = 'tv_panel';
    public const MODALITY_DASHBOARD = 'dashboard';

    public const SCOPE_MUNICIPAL = 'municipal';
    public const SCOPE_HEALTH = 'health';
    public const SCOPE_OPERATOR = 'operator';
    public const SCOPE_UNIT = 'unit';

    public const THEME_LIGHT = 'light';
    public const THEME_DARK = 'dark';

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $slug = '';

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $name = '';

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: Types::STRING, length: 24)]
    private string $modality = self::MODALITY_TV_PANEL;

    #[ORM\Column(type: Types::STRING, length: 32)]
    private string $scopeType = self::SCOPE_MUNICIPAL;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $scopeLabel = null;

    #[ORM\Column(type: Types::INTEGER)]
    private int $refreshSeconds = 30;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $theme = self::THEME_LIGHT;

    /** @var list<array{widgetId: string, title?: string, span: int, position: int, scopeFilter?: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $layoutConfig = [];

    #[ORM\Column(type: Types::STRING, length: 50)]
    private string $createdBy = '';

    #[ORM\Column(type: Types::STRING, length: 50)]
    private string $updatedBy = '';

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): void
    {
        $this->slug = $slug;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getModality(): string
    {
        return $this->modality;
    }

    public function setModality(string $modality): void
    {
        $this->modality = $modality;
    }

    public function getScopeType(): string
    {
        return $this->scopeType;
    }

    public function setScopeType(string $scopeType): void
    {
        $this->scopeType = $scopeType;
    }

    public function getScopeLabel(): ?string
    {
        return $this->scopeLabel;
    }

    public function setScopeLabel(?string $scopeLabel): void
    {
        $this->scopeLabel = $scopeLabel;
    }

    public function getRefreshSeconds(): int
    {
        return $this->refreshSeconds;
    }

    public function setRefreshSeconds(int $refreshSeconds): void
    {
        $this->refreshSeconds = $refreshSeconds;
    }

    public function getTheme(): string
    {
        return $this->theme;
    }

    public function setTheme(string $theme): void
    {
        $this->theme = $theme;
    }

    /**
     * @return list<array{widgetId: string, title?: string, span: int, position: int, scopeFilter?: string}>
     */
    public function getLayoutConfig(): array
    {
        return $this->layoutConfig;
    }

    /**
     * @param list<array{widgetId: string, title?: string, span: int, position: int, scopeFilter?: string}> $layoutConfig
     */
    public function setLayoutConfig(array $layoutConfig): void
    {
        $this->layoutConfig = $layoutConfig;
    }

    public function getCreatedBy(): string
    {
        return $this->createdBy;
    }

    public function setCreatedBy(string $createdBy): void
    {
        $this->createdBy = $createdBy;
    }

    public function getUpdatedBy(): string
    {
        return $this->updatedBy;
    }

    public function setUpdatedBy(string $updatedBy): void
    {
        $this->updatedBy = $updatedBy;
    }
}
