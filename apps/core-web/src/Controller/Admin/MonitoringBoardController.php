<?php

namespace App\Controller\Admin;

use App\Entity\Operations\MonitoringBoard;
use App\Entity\User;
use App\Service\Operations\DashboardCatalog;
use App\Service\Operations\MonitoringBoardStore;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Manages configurable operational dashboards and read-only 16:9 TV monitoring panels.
 */
#[IsGranted(User::ROLE_ADMIN)]
final class MonitoringBoardController extends AbstractController
{
    #[Route('/admin/configuracoes/paineis', name: 'admin_monitoring_boards_index', methods: ['GET'])]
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
    public function tv(
        MonitoringBoardStore $store,
        DashboardCatalog $catalog,
        ?int $id = null,
    ): Response {
        if (null !== $id) {
            $board = $store->findActiveTvPanel($id);
            if (!$board instanceof MonitoringBoard) {
                throw $this->createNotFoundException();
            }
            $layout = $board->getLayoutConfig();
            $title = $board->getName();
            $scopeLabel = $board->getScopeLabel() ?? 'Visao municipal autorizada';
            $refreshSeconds = $board->getRefreshSeconds();
            $theme = $board->getTheme();
        } else {
            $board = $store->findActiveTvPanel();
            $layout = $board instanceof MonitoringBoard ? $board->getLayoutConfig() : $store->defaultLayout(MonitoringBoard::MODALITY_TV_PANEL);
            $title = $board instanceof MonitoringBoard ? $board->getName() : 'Painel de Monitoramento Operacional';
            $scopeLabel = $board instanceof MonitoringBoard ? ($board->getScopeLabel() ?? 'Visao municipal autorizada') : 'Visao municipal padrao';
            $refreshSeconds = $board instanceof MonitoringBoard ? $board->getRefreshSeconds() : 30;
            $theme = $board instanceof MonitoringBoard ? $board->getTheme() : MonitoringBoard::THEME_LIGHT;
        }

        $widgets = $catalog->resolveLayout(MonitoringBoard::MODALITY_TV_PANEL, $layout, $board?->getScopeType() ?? MonitoringBoard::SCOPE_MUNICIPAL);

        $response = $this->render('admin/monitoring_board/tv.html.twig', [
            'board' => $board,
            'title' => $title,
            'scopeLabel' => $scopeLabel,
            'refreshSeconds' => $refreshSeconds,
            'theme' => $theme,
            'widgets' => $widgets,
            'generatedAt' => new \DateTimeImmutable(),
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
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
