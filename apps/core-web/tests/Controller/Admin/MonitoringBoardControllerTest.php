<?php

namespace App\Tests\Controller\Admin;

use App\Controller\Admin\MonitoringBoardController;
use App\Entity\Operations\Driver;
use App\Entity\Operations\MonitoringBoard;
use App\Entity\Operations\OperationalDriverSession;
use App\Entity\Operations\TransportOperator;
use App\Entity\Operations\Vehicle;
use App\Entity\Organization\AuthorizationGrant;
use App\Entity\Organization\Organization;
use App\Entity\Organization\OrganizationType;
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
            ['GET', '/pt_BR/admin/painel-monitoramento/dados'],
            ['GET', '/pt_BR/admin/painel-monitoramento/1/dados'],
        ] as [$method, $url]) {
            $this->client->request($method, $url);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testAuthorizedHealthManagerSeesOnlyHealthScopedTvIndicatorsAndRevocationBlocksAccess(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(User::class, $admin);

        $orgType = new OrganizationType('sec_tv_'.bin2hex(random_bytes(3)), 'Secretaria TV');
        $healthOrg = new Organization('Secretaria de Saude Sintetica', $orgType);
        $educationOrg = new Organization('Secretaria de Educacao Sintetica', $orgType);
        $em->persist($orgType);
        $em->persist($healthOrg);
        $em->persist($educationOrg);

        $healthManager = new User();
        $healthManager->setUsername('gestor_tv_saude_'.bin2hex(random_bytes(3)));
        $healthManager->setFullName('Gestor Saude TV');
        $healthManager->setEmail($healthManager->getUsername().'@example.test');
        $healthManager->setPassword('unused');
        $healthManager->setRoles([User::ROLE_MANAGER]);
        $em->persist($healthManager);

        $eduManager = new User();
        $eduManager->setUsername('gestor_tv_edu_'.bin2hex(random_bytes(3)));
        $eduManager->setFullName('Gestor Educacao TV');
        $eduManager->setEmail($eduManager->getUsername().'@example.test');
        $eduManager->setPassword('unused');
        $eduManager->setRoles([User::ROLE_MANAGER]);
        $em->persist($eduManager);

        $healthGrant = new AuthorizationGrant(
            $healthManager,
            $healthOrg,
            MonitoringBoardController::GRANT_ACTION_READ,
            MonitoringBoardController::GRANT_MODULE_HEALTH,
            MonitoringBoardController::GRANT_RESOURCE_MONITORING_BOARD,
            $admin,
        );
        $eduGrant = new AuthorizationGrant(
            $eduManager,
            $educationOrg,
            MonitoringBoardController::GRANT_ACTION_READ,
            'education',
            MonitoringBoardController::GRANT_RESOURCE_MONITORING_BOARD,
            $admin,
        );
        $em->persist($healthGrant);
        $em->persist($eduGrant);

        $healthVehicleActive = new Vehicle();
        $healthVehicleActive->setPlate('SAU1A01');
        $healthVehicleActive->setModel('Ambulancia Sintetica');
        $healthVehicleActive->setCapacity(4);
        $healthVehicleActive->setOperationalStatus('Ativo');
        $healthVehicleActive->setAssignedDepartment('Secretaria de Saude');
        $em->persist($healthVehicleActive);

        $healthVehicleMaint = new Vehicle();
        $healthVehicleMaint->setPlate('SAU2B02');
        $healthVehicleMaint->setModel('Van Saude Sintetica');
        $healthVehicleMaint->setCapacity(12);
        $healthVehicleMaint->setOperationalStatus('Manutencao');
        $healthVehicleMaint->setAssignedDepartment('Secretaria de Saude');
        $em->persist($healthVehicleMaint);

        $eduVehicle = new Vehicle();
        $eduVehicle->setPlate('EDU3C03');
        $eduVehicle->setModel('Onibus Escolar Sintetico');
        $eduVehicle->setCapacity(40);
        $eduVehicle->setOperationalStatus('Ativo');
        $eduVehicle->setAssignedDepartment('Secretaria de Educacao');
        $em->persist($eduVehicle);

        $healthDriver = new Driver();
        $healthDriver->setFullName('Motorista Saude Sintetico');
        $healthDriver->setUsername('drv_tv_saude_'.bin2hex(random_bytes(3)));
        $healthDriver->setCpf('90111111111');
        $healthDriver->setCnh('CNH-TV-SAU-1');
        $healthDriver->setCnhCategory('D');
        $healthDriver->setCnhExpiryDate(new \DateTimeImmutable('2030-12-31'));
        $healthDriver->setStatus('Ativo');
        $healthDriver->setOrganization($healthOrg);
        $em->persist($healthDriver);

        $eduDriver = new Driver();
        $eduDriver->setFullName('Motorista Educacao Sintetico');
        $eduDriver->setUsername('drv_tv_edu_'.bin2hex(random_bytes(3)));
        $eduDriver->setCpf('90222222222');
        $eduDriver->setCnh('CNH-TV-EDU-1');
        $eduDriver->setCnhCategory('D');
        $eduDriver->setCnhExpiryDate(new \DateTimeImmutable('2030-12-31'));
        $eduDriver->setStatus('Ativo');
        $eduDriver->setOrganization($educationOrg);
        $em->persist($eduDriver);

        $healthSessionActive = new OperationalDriverSession($healthDriver, $healthVehicleActive, $healthOrg, null, null, $admin);
        $eduSessionActive = new OperationalDriverSession($eduDriver, $eduVehicle, $educationOrg, null, null, $admin);
        $em->persist($healthSessionActive);
        $em->persist($eduSessionActive);

        $healthBoard = new MonitoringBoard();
        $healthBoard->setName('TV Operacional Saude');
        $healthBoard->setSlug('tv-operacional-saude-'.bin2hex(random_bytes(3)));
        $healthBoard->setModality(MonitoringBoard::MODALITY_TV_PANEL);
        $healthBoard->setScopeType(MonitoringBoard::SCOPE_HEALTH);
        $healthBoard->setScopeLabel('Secretaria de Saude');
        $healthBoard->setRefreshSeconds(30);
        $healthBoard->setTheme(MonitoringBoard::THEME_DARK);
        $healthBoard->setIsActive(true);
        $healthBoard->setCreatedBy($admin->getUserIdentifier());
        $healthBoard->setUpdatedBy($admin->getUserIdentifier());
        $healthBoard->setLayoutConfig([
            ['widgetId' => 'fleet_operational_vehicles', 'title' => 'Frota Saude Ativa', 'span' => 1, 'position' => 1, 'scopeFilter' => ''],
            ['widgetId' => 'fleet_vehicles_unavailable', 'title' => 'Frota Saude Manutencao', 'span' => 1, 'position' => 2, 'scopeFilter' => ''],
            ['widgetId' => 'fleet_vehicles_in_use', 'title' => 'Veiculos em Uso', 'span' => 1, 'position' => 3, 'scopeFilter' => ''],
            ['widgetId' => 'operational_sessions_active', 'title' => 'Viagens em Andamento', 'span' => 1, 'position' => 4, 'scopeFilter' => ''],
            ['widgetId' => 'education_transport_requests', 'title' => 'Educacao Bloqueada', 'span' => 1, 'position' => 5, 'scopeFilter' => ''],
        ]);
        $em->persist($healthBoard);

        $municipalBoard = new MonitoringBoard();
        $municipalBoard->setName('TV Municipal Geral');
        $municipalBoard->setSlug('tv-municipal-geral-'.bin2hex(random_bytes(3)));
        $municipalBoard->setModality(MonitoringBoard::MODALITY_TV_PANEL);
        $municipalBoard->setScopeType(MonitoringBoard::SCOPE_MUNICIPAL);
        $municipalBoard->setScopeLabel('Municipal');
        $municipalBoard->setRefreshSeconds(30);
        $municipalBoard->setTheme(MonitoringBoard::THEME_LIGHT);
        $municipalBoard->setIsActive(true);
        $municipalBoard->setCreatedBy($admin->getUserIdentifier());
        $municipalBoard->setUpdatedBy($admin->getUserIdentifier());
        $municipalBoard->setLayoutConfig([
            ['widgetId' => 'fleet_operational_vehicles', 'title' => 'Frota Municipal', 'span' => 1, 'position' => 1, 'scopeFilter' => ''],
        ]);
        $em->persist($municipalBoard);
        $em->flush();

        // 1. Authorized Health manager can read Health TV panel (HTML + JSON), strictly scoped to Health
        $this->client->loginUser($healthManager);
        $this->client->request('GET', '/pt_BR/admin/painel-monitoramento/'.$healthBoard->getId());
        self::assertResponseIsSuccessful();
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertSelectorNotExists('#admin-settings-menu');
        self::assertSelectorTextContains('h1', 'TV Operacional Saude');

        $this->client->request('GET', '/pt_BR/admin/painel-monitoramento/'.$healthBoard->getId().'/dados');
        self::assertResponseIsSuccessful();
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        $json = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(MonitoringBoard::SCOPE_HEALTH, $json['scopeType']);
        $byId = [];
        foreach ($json['widgets'] as $w) {
            $byId[$w['widgetId']] = $w;
        }
        self::assertSame(1, $byId['fleet_operational_vehicles']['value']);
        self::assertSame(1, $byId['fleet_vehicles_unavailable']['value']);
        self::assertSame(1, $byId['fleet_vehicles_in_use']['value']);
        self::assertSame(1, $byId['operational_sessions_active']['value']);
        self::assertFalse($byId['education_transport_requests']['available']);
        self::assertSame('—', $byId['education_transport_requests']['value']);

        // Health manager cannot access non-Health board or admin CRUD
        $this->client->request('GET', '/pt_BR/admin/painel-monitoramento/'.$municipalBoard->getId());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/pt_BR/admin/painel-monitoramento/'.$municipalBoard->getId().'/dados');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/pt_BR/admin/configuracoes/paineis');
        self::assertResponseStatusCodeSame(403);

        // 2. Education manager cannot access Health TV panel
        $this->client->loginUser($eduManager);
        $this->client->request('GET', '/pt_BR/admin/painel-monitoramento');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/pt_BR/admin/painel-monitoramento/'.$healthBoard->getId().'/dados');
        self::assertResponseStatusCodeSame(403);

        // 3. Revoking the Health grant immediately blocks access
        $freshEm = static::getContainer()->get(EntityManagerInterface::class);
        $managedGrant = $freshEm->find(AuthorizationGrant::class, $healthGrant->getId());
        $managedAdmin = static::getContainer()->get(UserRepository::class)->findOneByUsername('jane_admin');
        self::assertInstanceOf(AuthorizationGrant::class, $managedGrant);
        self::assertInstanceOf(User::class, $managedAdmin);
        $managedGrant->revoke($managedAdmin, new \DateTimeImmutable('-1 second'));
        $freshEm->flush();

        $this->client->loginUser($healthManager);
        $this->client->request('GET', '/pt_BR/admin/painel-monitoramento/'.$healthBoard->getId());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/pt_BR/admin/painel-monitoramento/'.$healthBoard->getId().'/dados');
        self::assertResponseStatusCodeSame(403);
    }
}
