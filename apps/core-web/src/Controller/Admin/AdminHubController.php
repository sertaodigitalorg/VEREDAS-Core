<?php

namespace App\Controller\Admin;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AdminHubController extends AbstractController
{
    #[Route('/admin/gestao', name: 'admin_management_hub', methods: ['GET'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function managementHub(): Response
    {
        return $this->render('admin/catalog/card_hub.html.twig', [
            'title' => 'Gestão',
            'description' => 'Contas, acessos e estrutura administrativa do VEREDAS organizados em cards.',
            'eyebrow' => 'Administração',
            'sections' => [[
                'title' => '',
                'description' => '',
                'cards' => [
                    $this->plannedCard('Administradores', 'Visão prevista das contas com acesso administrativo integral.', 'tabler:user-shield', 'admin_management_planned', 'administradores'),
                    $this->registryCard('Gestores', 'Cadastro de gestores com conta vinculada ao Portal do Gestor.', 'tabler:user-check', 'gestores'),
                    $this->registryCard('Supervisores', 'Cadastro de supervisores com conta de acesso vinculada.', 'tabler:user-heart', 'monitores'),
                    $this->plannedCard('Equipe operacional', 'Estrutura prevista para organizar a equipe operacional e seus vínculos.', 'tabler:users-group', 'admin_management_planned', 'equipe-operacional'),
                    $this->registryCard('Usuários internos', 'Usuários com acesso ao backoffice e à operação administrativa.', 'tabler:users', 'usuarios-internos'),
                    $this->availableCard('Solicitações de acesso', 'Filas de aprovação de gestores e supervisores.', 'tabler:clipboard-text', $this->generateUrl('admin_access_requests_hub')),
                    $this->plannedCard('Órgãos e secretarias', 'Estrutura prevista para órgãos, secretarias e suas concessões de acesso.', 'tabler:building-community', 'admin_management_planned', 'orgaos-secretarias'),
                    $this->plannedCard('Unidades administrativas', 'Estrutura prevista para unidades administrativas e sua hierarquia.', 'tabler:building-warehouse', 'admin_management_planned', 'unidades-administrativas'),
                    $this->plannedCard('Cargos e funções', 'Estrutura prevista para cargos, funções e responsabilidades.', 'tabler:id-badge-2', 'admin_management_planned', 'cargos-funcoes'),
                ],
            ]],
        ]);
    }

    #[Route('/admin/gestao/solicitacoes-de-acesso', name: 'admin_access_requests_hub', methods: ['GET'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function accessRequestsHub(): Response
    {
        return $this->render('admin/catalog/card_hub.html.twig', [
            'title' => 'Solicitações de acesso',
            'description' => 'Revise e aprove as solicitações de acesso de gestores e supervisores.',
            'eyebrow' => 'Gestão',
            'sections' => [[
                'title' => '',
                'description' => '',
                'cards' => [
                    $this->availableCard('Solicitações de gestores', 'Revise, edite, aprove, recuse ou remova pedidos de acesso para novos gestores.', 'tabler:user-check', $this->generateUrl('admin_manager_portal'), 'Abrir solicitações'),
                    $this->availableCard('Solicitações de supervisores', 'Valide pedidos de cadastro de supervisores para liberar o acesso operacional.', 'tabler:user-heart', $this->generateUrl('admin_supervisor_registration_index'), 'Abrir solicitações'),
                ],
            ]],
        ]);
    }

    #[Route('/admin/configuracoes', name: 'admin_settings_hub', methods: ['GET'])]
    #[IsGranted(User::ROLE_INSTITUTIONAL_CONTENT_EDITOR)]
    public function settingsHub(): Response
    {
        $isAdmin = $this->isGranted(User::ROLE_ADMIN);
        $layoutCards = [
            $this->availableCard('Mural de comunicados', 'Edite o layout e o conteúdo público do mural de comunicados.', 'tabler:speakerphone', $this->generateUrl('admin_blog_public_content'), 'Abrir editor'),
            $this->availableCard('Hub de Módulos', 'Edite a página pública do hub de módulos.', 'tabler:category', $this->generateUrl('admin_hub_public_content'), 'Abrir editor'),
            $this->availableCard('Páginas públicas de Educação e Saúde', 'Edite as páginas públicas dos módulos de Educação e Saúde.', 'tabler:layout-grid', $this->generateUrl('admin_module_public_content'), 'Abrir editor'),
            $this->availableCard('Login público', 'Edite o conteúdo e a identidade da página pública de login.', 'tabler:login', $this->generateUrl('admin_login_public_content'), 'Abrir editor'),
        ];
        if ($isAdmin) {
            $layoutCards[] = $this->availableCard('Páginas de erro (403, 404 e 500)', 'Personalize a identidade visual, mensagens e suporte das páginas padrão de erro do município.', 'tabler:alert-triangle', $this->generateUrl('admin_error_pages_public_content'), 'Abrir editor');
            $layoutCards[] = $this->availableCard('Logo do motorista', 'Configure a logo exibida no login do motorista.', 'tabler:steering-wheel', $this->generateUrl('admin_driver_login_branding'), 'Configurar logo');
            $layoutCards[] = $this->availableCard('Logo do supervisor', 'Configure a logo exibida no login do supervisor.', 'tabler:user-heart', $this->generateUrl('admin_supervisor_login_branding'), 'Configurar logo');
        }

        $sections = [[
            'title' => 'Layout',
            'description' => 'Páginas públicas, login e identidade visual dos canais.',
            'cards' => $layoutCards,
        ]];

        if ($isAdmin) {
            $sections[] = [
                'title' => 'Administração',
                'description' => 'Identidade institucional, permissões, dispositivos e parâmetros do sistema.',
                'cards' => [
                    $this->availableCard('Identidade institucional', 'Configure a identificação institucional e municipal do sistema.', 'tabler:building-community', $this->generateUrl('admin_institutional_settings'), 'Abrir configuração'),
                    $this->plannedRegistryCard('Perfis e permissões', 'Estrutura de autorização para limitar acesso a módulos, cadastros e ações sensíveis.', 'tabler:shield-check', 'perfis-permissoes'),
                    $this->plannedRegistryCard('Dispositivos Edge', 'Unidades embarcadas, identidade do Edge e sincronização com o Core.', 'tabler:device-laptop', 'dispositivos-edge'),
                    $this->plannedCard('Parâmetros do sistema', 'Estrutura prevista para parâmetros gerais de funcionamento do sistema.', 'tabler:settings', 'admin_settings_planned', 'parametros-sistema'),
                    $this->plannedCard('Integrações', 'Estrutura prevista para integrações com serviços e sistemas externos.', 'tabler:link', 'admin_settings_planned', 'integracoes'),
                    $this->plannedCard('Auditoria', 'Estrutura prevista para consulta de registros de auditoria administrativa.', 'tabler:list-details', 'admin_settings_planned', 'auditoria'),
                    $this->availableCard('Dashboard e painéis', 'Configure dashboards operacionais e painéis de monitoramento.', 'tabler:layout-dashboard', $this->generateUrl('admin_monitoring_boards_index'), 'Abrir painéis'),
                    $this->availableCard('Painel de Monitoramento', 'Abra o painel de monitoramento em tela cheia.', 'tabler:activity-heartbeat', $this->generateUrl('admin_monitoring_tv_default'), 'Abrir painel'),
                ],
            ];
        }

        return $this->render('admin/catalog/card_hub.html.twig', [
            'title' => 'Configurações',
            'description' => 'Layout das páginas públicas e administração do sistema organizados em cards.',
            'eyebrow' => 'Administração',
            'sections' => $sections,
        ]);
    }

    #[Route('/admin/gestao/estrutura/{slug}', name: 'admin_management_planned', requirements: ['slug' => 'administradores|equipe-operacional|orgaos-secretarias|unidades-administrativas|cargos-funcoes'], methods: ['GET'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function managementPlanned(string $slug): Response
    {
        return $this->renderPlanned($slug, $this->managementPlannedResources(), 'Gestão', 'admin_management_hub');
    }

    #[Route('/admin/configuracoes/estrutura/{slug}', name: 'admin_settings_planned', requirements: ['slug' => 'parametros-sistema|integracoes|auditoria'], methods: ['GET'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function settingsPlanned(string $slug): Response
    {
        return $this->renderPlanned($slug, $this->settingsPlannedResources(), 'Configurações', 'admin_settings_hub');
    }

    /**
     * @return array{title: string, description: string, icon: string, status: string, action: string, url: string}
     */
    private function card(string $title, string $description, string $icon, string $status, string $action, string $url): array
    {
        return [
            'title' => $title,
            'description' => $description,
            'icon' => $icon,
            'status' => $status,
            'action' => $action,
            'url' => $url,
        ];
    }

    private function availableCard(string $title, string $description, string $icon, string $url, string $action = 'Abrir'): array
    {
        return $this->card($title, $description, $icon, 'Disponível', $action, $url);
    }

    private function registryCard(string $title, string $description, string $icon, string $slug): array
    {
        return $this->card($title, $description, $icon, 'Cadastro disponível', 'Abrir cadastro', $this->generateUrl('admin_operations_registry', ['slug' => $slug]));
    }

    private function plannedRegistryCard(string $title, string $description, string $icon, string $slug): array
    {
        return $this->card($title, $description, $icon, 'Estrutura prevista', 'Ver estrutura prevista', $this->generateUrl('admin_operations_registry', ['slug' => $slug]));
    }

    private function plannedCard(string $title, string $description, string $icon, string $route, string $slug): array
    {
        return $this->card($title, $description, $icon, 'Estrutura prevista', 'Ver estrutura prevista', $this->generateUrl($route, ['slug' => $slug]));
    }

    /**
     * @param array<string, array{title: string, description: string, fields: list<string>, dependencies: list<string>}> $resources
     */
    private function renderPlanned(string $slug, array $resources, string $hubTitle, string $hubRoute): Response
    {
        if (!isset($resources[$slug])) {
            throw $this->createNotFoundException('Estrutura prevista não encontrada.');
        }

        return $this->render('admin/catalog/resource.html.twig', [
            'resource' => $resources[$slug],
            'hubTitle' => $hubTitle,
            'hubRoute' => $hubRoute,
        ]);
    }

    /**
     * @return array<string, array{title: string, description: string, fields: list<string>, dependencies: list<string>}> 
     */
    private function managementPlannedResources(): array
    {
        return [
            'administradores' => [
                'title' => 'Administradores',
                'description' => 'Visão prevista das contas com acesso administrativo integral, ainda sem cadastro próprio.',
                'fields' => ['Nome completo', 'Nome de usuário', 'E-mail', 'Perfil', 'Status'],
                'dependencies' => ['Usuários internos', 'Perfis e permissões'],
            ],
            'equipe-operacional' => [
                'title' => 'Equipe operacional',
                'description' => 'Estrutura prevista para organizar a equipe operacional e seus vínculos com módulos e unidades.',
                'fields' => ['Nome completo', 'Função', 'Unidade administrativa', 'Módulo', 'Status'],
                'dependencies' => ['Usuários internos', 'Cargos e funções', 'Unidades administrativas'],
            ],
            'orgaos-secretarias' => [
                'title' => 'Órgãos e secretarias',
                'description' => 'Estrutura prevista para órgãos e secretarias, reaproveitando as organizações e concessões existentes quando o cadastro for implantado.',
                'fields' => ['Nome', 'Tipo', 'Órgão superior', 'Responsável', 'Status'],
                'dependencies' => ['Unidades administrativas', 'Perfis e permissões'],
            ],
            'unidades-administrativas' => [
                'title' => 'Unidades administrativas',
                'description' => 'Estrutura prevista para unidades administrativas e sua hierarquia dentro dos órgãos e secretarias.',
                'fields' => ['Nome', 'Órgão ou secretaria', 'Unidade superior', 'Responsável', 'Status'],
                'dependencies' => ['Órgãos e secretarias'],
            ],
            'cargos-funcoes' => [
                'title' => 'Cargos e funções',
                'description' => 'Estrutura prevista para cargos, funções e responsabilidades das equipes.',
                'fields' => ['Nome', 'Descrição', 'Unidade administrativa', 'Status'],
                'dependencies' => ['Unidades administrativas', 'Equipe operacional'],
            ],
        ];
    }

    /**
     * @return array<string, array{title: string, description: string, fields: list<string>, dependencies: list<string>}> 
     */
    private function settingsPlannedResources(): array
    {
        return [
            'parametros-sistema' => [
                'title' => 'Parâmetros do sistema',
                'description' => 'Estrutura prevista para parâmetros gerais de funcionamento do sistema, ainda sem editor próprio.',
                'fields' => ['Nome do parâmetro', 'Valor', 'Escopo', 'Descrição', 'Status'],
                'dependencies' => ['Perfis e permissões'],
            ],
            'integracoes' => [
                'title' => 'Integrações',
                'description' => 'Estrutura prevista para integrações com serviços e sistemas externos, ainda sem cadastro próprio.',
                'fields' => ['Nome', 'Tipo', 'Endpoint', 'Credencial', 'Status'],
                'dependencies' => ['Parâmetros do sistema', 'Auditoria'],
            ],
            'auditoria' => [
                'title' => 'Auditoria',
                'description' => 'Estrutura prevista para consulta de registros de auditoria administrativa.',
                'fields' => ['Data e hora', 'Usuário', 'Ação', 'Recurso', 'Resultado'],
                'dependencies' => ['Usuários internos'],
            ],
        ];
    }
}
