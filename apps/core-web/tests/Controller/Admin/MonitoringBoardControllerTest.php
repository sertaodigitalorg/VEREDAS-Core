<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Operations\MonitoringBoard;
use App\Entity\Operations\TransportOperator;
use App\Entity\Operations\Vehicle;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MonitoringBoardControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $admin = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $admin);
        $this->client->loginUser($admin);
    }

    public function testCreateSixIndependentTvPanelsPreviewDuplicateToggleAndDelete(): void
    {
        $names = [
            ['Painel Secretaria', 'secretaria', 'Secretaria de Saude'],
            ['Painel Motoristas', 'motoristas', 'Operacao de Campo'],
            ['Painel UPA Vila Nova', 'upa-vila-nova', 'UPA Vila Nova'],
            ['Painel UPA Centro', 'upa-centro', 'UPA Centro'],
            ['Painel Garagem', 'garagem', 'Garagem Municipal'],
            ['Painel Educacao', 'educacao', 'Secretaria de Educacao'],
        ];

        $ids = [];
        foreach ($names as [$name, $slug, $scopeLabel]) {
            $crawler = $this->client->request('GET', '/pt_BR/admin/configuracoes/paineis/new');
            self::assertResponseIsSuccessful();
            $token = $crawler->filter('input[name="_token"]')->attr('value');

            $this->client->request('POST', '/pt_BR/admin/configuracoes/paineis/new', [
                '_token' => $token,
                'action' => 'save',
                'name' => $name,
                'slug' => $slug,
                'modality' => MonitoringBoard::MODALITY_TV_PANEL,
                'scopeType' => MonitoringBoard::SCOPE_UNIT,
                'scopeLabel' => $scopeLabel,
                'refreshSeconds' => '30',
                'theme' => MonitoringBoard::THEME_DARK,
                'isActive' => '1',
                'widgets' => [
                    'fleet_operational_vehicles' => ['widgetId' => 'fleet_operational_vehicles', 'enabled' => '1', 'title' => 'Frota '.$scopeLabel, 'position' => '1', 'span' => '2'],
                    'drivers_online' => ['widgetId' => 'drivers_online', 'enabled' => '1', 'title' => 'Online agora', 'position' => '2', 'span' => '1'],
                ],
            ]);
            self::assertResponseRedirects();
            $location = $this->client->getResponse()->headers->get('Location') ?? '';
            self::assertMatchesRegularExpression('#/pt_BR/admin/configuracoes/paineis/(\d+)/edit$#', $location);
            preg_match('#/(\d+)/edit$#', $location, $m);
            $ids[] = (int) $m[1];
        }

        self::assertCount(6, array_unique($ids));

        // Verify TV panel renders without admin navbar and respects independent scope
        $tvCrawler = $this->client->request('GET', '/pt_BR/admin/painel-monitoramento/'.$ids[2]);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('body[data-tv-panel="true"][data-refresh-seconds="30"]');
        self::assertSelectorExists('script[type="module"][src*="monitoring-tv"]');
        self::assertSelectorNotExists('head > meta[http-equiv="refresh"]');
        self::assertSelectorExists('#tv-connection-alert[role="status"][hidden]');
        self::assertSelectorExists('#tv-fullscreen');
        self::assertSelectorExists('#tv-login[hidden]');
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertSelectorNotExists('#admin-settings-menu');
        self::assertSelectorTextContains('h1', 'Painel UPA Vila Nova');
        self::assertSelectorTextContains('.tv-meta', 'UPA Vila Nova');
        self::assertSelectorTextContains('.tv-label', 'Frota UPA Vila Nova');
        self::assertSelectorTextContains('.tv-value', '—');
        self::assertSelectorTextContains('body', 'Dados indisponíveis para este escopo.');

        // Preview does not persist changes
        $editCrawler = $this->client->request('GET', '/pt_BR/admin/configuracoes/paineis/'.$ids[0].'/edit');
        $editToken = $editCrawler->filter('input[name="_token"]')->attr('value');
        $this->client->request('POST', '/pt_BR/admin/configuracoes/paineis/'.$ids[0].'/edit', [
            '_token' => $editToken,
            'action' => 'preview',
            'name' => 'Painel Secretaria Preview',
            'slug' => 'secretaria',
            'modality' => MonitoringBoard::MODALITY_TV_PANEL,
            'scopeType' => MonitoringBoard::SCOPE_UNIT,
            'scopeLabel' => 'Secretaria de Saude',
            'refreshSeconds' => '45',
            'theme' => MonitoringBoard::THEME_LIGHT,
            'isActive' => '1',
            'widgets' => [
                'checklists_open_returns' => ['widgetId' => 'checklists_open_returns', 'enabled' => '1', 'title' => 'Retornos em aberto', 'position' => '1', 'span' => '2'],
            ],
        ]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[aria-label="Prévia do painel"]', 'Retornos em aberto');
        self::assertSelectorTextContains('[aria-label="Prévia do painel"] .metric-value', '—');
        $this->client->request('GET', '/pt_BR/admin/painel-monitoramento/'.$ids[0]);
        self::assertSelectorTextContains('h1', 'Painel Secretaria');

        // Duplicate creates inactive copy; inactive TV URL returns 404
        $indexCrawler = $this->client->request('GET', '/pt_BR/admin/configuracoes/paineis');
        self::assertResponseIsSuccessful();
        $dupForm = $indexCrawler->filter(sprintf('form[action="/pt_BR/admin/configuracoes/paineis/%d/duplicate"]', $ids[0]));
        $this->client->submit($dupForm->form());
        self::assertResponseRedirects();
        $copyLocation = $this->client->getResponse()->headers->get('Location') ?? '';
        preg_match('#/(\d+)/edit$#', $copyLocation, $copyMatch);
        $copyId = (int) $copyMatch[1];

        $this->client->request('GET', '/pt_BR/admin/painel-monitoramento/'.$copyId);
        self::assertResponseStatusCodeSame(404);

        // Toggle deactivates original TV panel -> 404 on TV URL, other panels remain active
        $indexCrawler = $this->client->request('GET', '/pt_BR/admin/configuracoes/paineis');
        $this->client->submit($indexCrawler->filter(sprintf('form[action="/pt_BR/admin/configuracoes/paineis/%d/toggle"]', $ids[0]))->form());
        self::assertResponseRedirects('/pt_BR/admin/configuracoes/paineis');
        $this->client->request('GET', '/pt_BR/admin/painel-monitoramento/'.$ids[0]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/pt_BR/admin/painel-monitoramento/'.$ids[1]);
        self::assertResponseIsSuccessful();

        // Delete copy
        $indexCrawler = $this->client->request('GET', '/pt_BR/admin/configuracoes/paineis');
        $this->client->submit($indexCrawler->filter(sprintf('form[action="/pt_BR/admin/configuracoes/paineis/%d/delete"]', $copyId))->form());
        self::assertResponseRedirects('/pt_BR/admin/configuracoes/paineis');
    }

    public function testDashboardModalityUpdatesDashboardWithoutAffectingTvPanelsAndValidatesInput(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $operator = new TransportOperator();
        $operator->setCompanyName('Viacao Norte');
        $operator->setCnpj('12345678000199');
        $operator->setContact('contato@norte.test');
        $operator->setContractType('Proprio');
        $operator->setStatus('Ativo');
        $em->persist($operator);

        $vehicle = new Vehicle();
        $vehicle->setPlate('NRT1234');
        $vehicle->setModel('Sprinter');
        $vehicle->setCapacity(15);
        $vehicle->setOperationalStatus('Ativo');
        $vehicle->setOperator($operator);
        $em->persist($vehicle);
        $em->flush();

        $crawler = $this->client->request('GET', '/pt_BR/admin/configuracoes/paineis/new?modality=dashboard');
        $token = $crawler->filter('input[name="_token"]')->attr('value');

        // Validation error -> 422
        $this->client->request('POST', '/pt_BR/admin/configuracoes/paineis/new', [
            '_token' => $token,
            'action' => 'save',
            'name' => 'AB',
            'slug' => 'dash-invalido',
            'modality' => MonitoringBoard::MODALITY_DASHBOARD,
            'refreshSeconds' => '5',
            'widgets' => [],
        ]);
        self::assertResponseStatusCodeSame(422);

        // Save valid dashboard configuration
        $this->client->request('POST', '/pt_BR/admin/configuracoes/paineis/new', [
            '_token' => $token,
            'action' => 'save',
            'name' => 'Dashboard Frota Norte',
            'slug' => 'dashboard-frota-norte',
            'modality' => MonitoringBoard::MODALITY_DASHBOARD,
            'scopeType' => MonitoringBoard::SCOPE_OPERATOR,
            'scopeLabel' => 'Viacao Norte',
            'refreshSeconds' => '60',
            'theme' => MonitoringBoard::THEME_LIGHT,
            'isActive' => '1',
            'widgets' => [
                'fleet_operational_vehicles' => ['widgetId' => 'fleet_operational_vehicles', 'enabled' => '1', 'title' => 'Frota Norte Ativa', 'scopeFilter' => 'Viacao Norte', 'position' => '1', 'span' => '2'],
            ],
        ]);
        self::assertResponseRedirects();

        $dashboard = $this->client->request('GET', '/pt_BR/admin/dashboard');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.metric-label', 'Frota Norte Ativa');
        self::assertSelectorTextContains('.metric-value', '—');
        self::assertSelectorTextContains('body', 'Dados indisponíveis para este escopo.');
    }

    public static function nonAdminRoles(): iterable
    {
        yield 'gestor' => [User::ROLE_MANAGER];
        yield 'time tecnico' => [User::ROLE_OPERATIONS_TECHNICIAN];
        yield 'supervisor' => [User::ROLE_SUPERVISOR];
        yield 'usuario comum' => [User::ROLE_USER];
    }

    #[DataProvider('nonAdminRoles')]
    public function testNonAdminCannotAccessBoardsOrTvPanel(string $role): void
    {
        $user = new User();
        $user->setUsername('tv_rbac_'.bin2hex(random_bytes(4)));
        $user->setFullName('Usuario RBAC');
        $user->setEmail($user->getUsername().'@example.test');
        $user->setPassword('unused');
        $user->setRoles([$role]);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        $this->client->loginUser($user);
        foreach ([
            ['GET', '/pt_BR/admin/configuracoes/paineis'],
            ['GET', '/pt_BR/admin/configuracoes/paineis/new'],
            ['POST', '/pt_BR/admin/configuracoes/paineis/new'],
            ['GET', '/pt_BR/admin/painel-monitoramento'],
            ['GET', '/pt_BR/admin/painel-monitoramento/1'],
        ] as [$method, $url]) {
            $this->client->request($method, $url);
            self::assertResponseStatusCodeSame(403);
        }
    }
}
