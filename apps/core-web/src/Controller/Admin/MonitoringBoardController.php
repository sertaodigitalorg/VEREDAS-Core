<?php

namespace App\Controller\Admin;

use App\Entity\Operations\MonitoringBoard;
use App\Entity\User;
use App\Repository\AuthorizationGrantRepository;
use App\Service\Operations\DashboardCatalog;
use App\Service\Operations\MonitoringBoardStore;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Manages configurable operational dashboards and read-only 16:9 TV monitoring panels.
 */
final class MonitoringBoardController extends AbstractController
{
    public const GRANT_ACTION_READ = 'read';
    public const GRANT_MODULE_HEALTH = 'health';
    public const GRANT_RESOURCE_MONITORING_BOARD = 'monitoring_board';

    #[Route('/admin/configuracoes/paineis', name: 'admin_monitoring_boards_index', methods: ['GET'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function index(Request $request, MonitoringBoardStore $store): Response
    {
        $modality = $request->query->getString('modality');
        $search = $request->query->getString('q');

        return $this->render('admin/monitoring_board/index.html.twig', [
            'boards' => $store->listBoards('' !== $modality ? $modality : null, $search),
            'modality' => $modality,
            'search' => $search,
        ]);
    }

    #[Route('/admin/configuracoes/paineis/new', name: 'admin_monitoring_boards_new', methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function new(
        Request $request,
        MonitoringBoardStore $store,
        DashboardCatalog $catalog,
        EntityManagerInterface $entityManager,
        #[CurrentUser] User $editor,
    ): Response {
        $board = new MonitoringBoard();
        $board->setModality($request->query->getString('modality', MonitoringBoard::MODALITY_TV_PANEL));
        $board->setLayoutConfig($store->defaultLayout($board->getModality()));

        return $this->handleForm($request, $board, $store, $catalog, $entityManager, $editor, true);
    }

    #[Route('/admin/configuracoes/paineis/{id}/edit', name: 'admin_monitoring_boards_edit', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function edit(
        int $id,
        Request $request,
        MonitoringBoardStore $store,
        DashboardCatalog $catalog,
        EntityManagerInterface $entityManager,
        #[CurrentUser] User $editor,
    ): Response {
        $board = $entityManager->find(MonitoringBoard::class, $id);
        if (!$board instanceof MonitoringBoard) {
            throw $this->createNotFoundException();
        }

        return $this->handleForm($request, $board, $store, $catalog, $entityManager, $editor, false);
    }

    #[Route('/admin/configuracoes/paineis/{id}/duplicate', name: 'admin_monitoring_boards_duplicate', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function duplicate(
        int $id,
        Request $request,
        MonitoringBoardStore $store,
        EntityManagerInterface $entityManager,
        #[CurrentUser] User $editor,
    ): Response {
        if (!$this->isCsrfTokenValid('monitoring_board_action_'.$id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $board = $entityManager->find(MonitoringBoard::class, $id);
        if (!$board instanceof MonitoringBoard) {
            throw $this->createNotFoundException();
        }

        $copy = $store->duplicate($board, $editor->getUserIdentifier());
        $this->addFlash('success', sprintf('Painel "%s" duplicado como "%s" (inativo ate revisao).', $board->getName(), $copy->getName()));

        return $this->redirectToRoute('admin_monitoring_boards_edit', ['id' => $copy->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/configuracoes/paineis/{id}/toggle', name: 'admin_monitoring_boards_toggle', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function toggle(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
        #[CurrentUser] User $editor,
    ): Response {
        if (!$this->isCsrfTokenValid('monitoring_board_action_'.$id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $board = $entityManager->find(MonitoringBoard::class, $id);
        if (!$board instanceof MonitoringBoard) {
            throw $this->createNotFoundException();
        }

        $board->setIsActive(!$board->isActive());
        $board->setUpdatedBy($editor->getUserIdentifier());
        $board->touch();
        $entityManager->flush();

        $this->addFlash('success', $board->isActive() ? 'Painel ativado.' : 'Painel desativado.');

        return $this->redirectToRoute('admin_monitoring_boards_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/configuracoes/paineis/{id}/delete', name: 'admin_monitoring_boards_delete', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function delete(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$this->isCsrfTokenValid('monitoring_board_action_'.$id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $board = $entityManager->find(MonitoringBoard::class, $id);
        if (!$board instanceof MonitoringBoard) {
            throw $this->createNotFoundException();
        }

        $entityManager->remove($board);
        $entityManager->flush();
        $this->addFlash('success', 'Painel removido.');

        return $this->redirectToRoute('admin_monitoring_boards_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/painel-monitoramento', name: 'admin_monitoring_tv_default', methods: ['GET'])]
    #[Route('/admin/painel-monitoramento/{id}', name: 'admin_monitoring_tv_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function tv(
        MonitoringBoardStore $store,
        DashboardCatalog $catalog,
        AuthorizationGrantRepository $grants,
        #[CurrentUser] User $viewer,
        ?int $id = null,
    ): Response {
        $payload = $this->buildTvPayload($viewer, $grants, $store, $catalog, $id);

        $response = $this->render('admin/monitoring_board/tv.html.twig', $payload);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    #[Route('/admin/painel-monitoramento/dados', name: 'admin_monitoring_tv_data_default', methods: ['GET'])]
    #[Route('/admin/painel-monitoramento/{id}/dados', name: 'admin_monitoring_tv_data_show', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function tvData(
        MonitoringBoardStore $store,
        DashboardCatalog $catalog,
        AuthorizationGrantRepository $grants,
        #[CurrentUser] User $viewer,
        ?int $id = null,
    ): JsonResponse {
        $payload = $this->buildTvPayload($viewer, $grants, $store, $catalog, $id);

        $response = new JsonResponse([
            'title' => $payload['title'],
            'scopeType' => $payload['scopeType'],
            'scopeLabel' => $payload['scopeLabel'],
            'refreshSeconds' => $payload['refreshSeconds'],
            'generatedAt' => $payload['generatedAt']->format(\DateTimeInterface::ATOM),
            'widgets' => array_map(static fn (array $widget): array => [
                'widgetId' => $widget['widgetId'],
                'title' => $widget['title'],
                'description' => $widget['description'],
                'category' => $widget['category'],
                'span' => $widget['span'],
                'value' => $widget['value'],
                'available' => $widget['available'],
            ], $payload['widgets']),
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * @return array{
     *   board: ?MonitoringBoard,
     *   title: string,
     *   scopeType: string,
     *   scopeLabel: string,
     *   refreshSeconds: int,
     *   theme: string,
     *   widgets: list<array<string, mixed>>,
     *   generatedAt: \DateTimeImmutable
     * }
     */
    private function buildTvPayload(
        User $viewer,
        AuthorizationGrantRepository $grants,
        MonitoringBoardStore $store,
        DashboardCatalog $catalog,
        ?int $id,
    ): array {
        $isAdmin = $this->isGranted(User::ROLE_ADMIN);
        $authorizedOrganizationIds = null;

        if (!$isAdmin) {
            if (!$this->isGranted(User::ROLE_MANAGER)) {
                throw $this->createAccessDeniedException('Perfil sem permissao para acessar o painel de monitoramento.');
            }

            $authorizedOrganizationIds = $this->resolveActiveHealthGrantOrganizationIds($viewer, $grants);
            if ([] === $authorizedOrganizationIds) {
                throw $this->createAccessDeniedException('Acesso ao painel TV requer concessao setorial ativa no modulo Saude.');
            }
        }

        if (null !== $id) {
            $board = $store->findActiveTvPanel($id);
            if (!$board instanceof MonitoringBoard) {
                throw $this->createNotFoundException();
            }
            if (!$isAdmin && MonitoringBoard::SCOPE_HEALTH !== $board->getScopeType()) {
                throw $this->createAccessDeniedException('Painel fora do escopo setorial Saude autorizado.');
            }
            $layout = $board->getLayoutConfig();
            $title = $board->getName();
            $scopeType = $board->getScopeType();
            $scopeLabel = $board->getScopeLabel() ?? ($isAdmin ? 'Visao municipal autorizada' : 'Escopo setorial Saude autorizado');
            $refreshSeconds = $board->getRefreshSeconds();
            $theme = $board->getTheme();
        } elseif (!$isAdmin) {
            $board = $store->findActiveHealthTvPanel();
            $layout = $board instanceof MonitoringBoard ? $board->getLayoutConfig() : $store->defaultHealthTvLayout();
            $title = $board instanceof MonitoringBoard ? $board->getName() : 'Painel Operacional — Saude';
            $scopeType = MonitoringBoard::SCOPE_HEALTH;
            $scopeLabel = $board instanceof MonitoringBoard ? ($board->getScopeLabel() ?? 'Escopo setorial Saude autorizado') : 'Escopo setorial Saude autorizado';
            $refreshSeconds = $board instanceof MonitoringBoard ? $board->getRefreshSeconds() : 30;
            $theme = $board instanceof MonitoringBoard ? $board->getTheme() : MonitoringBoard::THEME_LIGHT;
        } else {
            $board = $store->findActiveTvPanel();
            $layout = $board instanceof MonitoringBoard ? $board->getLayoutConfig() : $store->defaultLayout(MonitoringBoard::MODALITY_TV_PANEL);
            $title = $board instanceof MonitoringBoard ? $board->getName() : 'Painel de Monitoramento Operacional';
            $scopeType = $board?->getScopeType() ?? MonitoringBoard::SCOPE_MUNICIPAL;
            $scopeLabel = $board instanceof MonitoringBoard ? ($board->getScopeLabel() ?? 'Visao municipal autorizada') : 'Visao municipal padrao';
            $refreshSeconds = $board instanceof MonitoringBoard ? $board->getRefreshSeconds() : 30;
            $theme = $board instanceof MonitoringBoard ? $board->getTheme() : MonitoringBoard::THEME_LIGHT;
        }

        $widgets = $catalog->resolveLayout(
            MonitoringBoard::MODALITY_TV_PANEL,
            $layout,
            $scopeType,
            $authorizedOrganizationIds,
        );

        return [
            'board' => $board,
            'title' => $title,
            'scopeType' => $scopeType,
            'scopeLabel' => $scopeLabel,
            'refreshSeconds' => $refreshSeconds,
            'theme' => $theme,
            'widgets' => $widgets,
            'generatedAt' => new \DateTimeImmutable(),
        ];
    }

    /**
     * @return list<int>
     */
    private function resolveActiveHealthGrantOrganizationIds(User $viewer, AuthorizationGrantRepository $grants): array
    {
        $organizationIds = [];
        foreach ($grants->findActiveForSubject($viewer) as $grant) {
            if (
                self::GRANT_ACTION_READ === $grant->getAction()
                && self::GRANT_MODULE_HEALTH === $grant->getModule()
                && self::GRANT_RESOURCE_MONITORING_BOARD === $grant->getResource()
            ) {
                $orgId = $grant->getOrganization()->getId();
                if (null !== $orgId) {
                    $organizationIds[$orgId] = $orgId;
                }
            }
        }

        return array_values($organizationIds);
    }

    private function handleForm(
        Request $request,
        MonitoringBoard $board,
        MonitoringBoardStore $store,
        DashboardCatalog $catalog,
        EntityManagerInterface $entityManager,
        User $editor,
        bool $isNew,
    ): Response {
        $errors = [];
        $previewWidgets = null;
        $values = [
            'name' => $board->getName(),
            'slug' => $board->getSlug(),
            'description' => $board->getDescription() ?? '',
            'modality' => $board->getModality(),
            'scopeType' => $board->getScopeType(),
            'scopeLabel' => $board->getScopeLabel() ?? '',
            'refreshSeconds' => $board->getRefreshSeconds(),
            'theme' => $board->getTheme(),
            'isActive' => $board->isActive(),
            'layoutConfig' => $board->getLayoutConfig(),
        ];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('monitoring_board_form', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $action = $request->request->getString('action', 'save');
            if ('restore' === $action) {
                $defaultLayout = $store->defaultLayout($board->getModality());
                if (!$isNew) {
                    $board->setLayoutConfig($defaultLayout);
                    $board->setUpdatedBy($editor->getUserIdentifier());
                    $board->touch();
                    $entityManager->flush();
                    $this->addFlash('success', 'Layout restaurado para o padrao da modalidade.');

                    return $this->redirectToRoute('admin_monitoring_boards_edit', ['id' => $board->getId()], Response::HTTP_SEE_OTHER);
                }
                $values['layoutConfig'] = $defaultLayout;
            } else {
                $submitted = $request->request->all();
                [$normalized, $errors] = $store->validateAndNormalize($submitted, $isNew ? null : $board);
                $values = $normalized + ['description' => $normalized['description'] ?? '', 'scopeLabel' => $normalized['scopeLabel'] ?? ''];

                if ([] === $errors && 'preview' === $action) {
                    $previewWidgets = $catalog->resolveLayout($normalized['modality'], $normalized['layoutConfig'], $normalized['scopeType']);
                } elseif ([] === $errors && 'save' === $action) {
                    $board->setName($normalized['name']);
                    $board->setSlug($normalized['slug']);
                    $board->setDescription($normalized['description']);
                    $board->setModality($normalized['modality']);
                    $board->setScopeType($normalized['scopeType']);
                    $board->setScopeLabel($normalized['scopeLabel']);
                    $board->setTheme($normalized['theme']);
                    $board->setRefreshSeconds($normalized['refreshSeconds']);
                    $board->setIsActive($normalized['isActive']);
                    $board->setLayoutConfig($normalized['layoutConfig']);
                    if ($isNew) {
                        $board->setCreatedBy($editor->getUserIdentifier());
                    }
                    $board->setUpdatedBy($editor->getUserIdentifier());
                    $board->touch();

                    $entityManager->persist($board);
                    $entityManager->flush();

                    $this->addFlash('success', $isNew ? 'Painel criado com sucesso.' : 'Painel atualizado com sucesso.');

                    return $this->redirectToRoute('admin_monitoring_boards_edit', ['id' => $board->getId()], Response::HTTP_SEE_OTHER);
                }
            }
        }

        $statusCode = [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY;

        return $this->render('admin/monitoring_board/form.html.twig', [
            'board' => $board,
            'isNew' => $isNew,
            'values' => $values,
            'errors' => $errors,
            'previewWidgets' => $previewWidgets,
            'definitions' => $catalog->allDefinitions(),
        ], new Response(status: $statusCode));
    }
}
