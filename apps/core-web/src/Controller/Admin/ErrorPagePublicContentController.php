<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\ErrorPagePublicContent;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_ADMIN)]
final class ErrorPagePublicContentController extends AbstractController
{
    private const PREVIEW_CODES = [403, 404, 500, 503];

    #[Route('/admin/layout/erros', name: 'admin_error_pages_public_content', methods: ['GET', 'POST'])]
    public function edit(Request $request, ErrorPagePublicContent $editor, #[CurrentUser] User $admin): Response
    {
        $values = $editor->resolve(ErrorPagePublicContent::LOCALE);
        $errors = [];
        $preview = false;
        $previewStatus = $this->resolvePreviewStatus($request->query->getInt('preview_status', 404));

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('error_pages_public_content', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $action = $request->request->getString('action');
            $previewStatus = $this->resolvePreviewStatus($request->request->getInt('preview_status', $previewStatus));

            if ('restore' === $action) {
                if ('1' !== $request->request->getString('confirm_restore')) {
                    $errors['restore'] = 'Confirme que deseja restaurar o padrão VEREDAS para as páginas de erro.';
                } else {
                    $editor->record(null, $admin->getUserIdentifier());
                    $this->addFlash('success', 'Padrão VEREDAS restaurado para as páginas de erro.');

                    return $this->redirectToRoute('admin_error_pages_public_content', status: Response::HTTP_SEE_OTHER);
                }
            } elseif (\in_array($action, ['preview', 'save'], true)) {
                $validation = $editor->validate($request->request->all());
                $values = $validation['values'];
                $errors = $validation['errors'];

                if ([] === $errors && 'save' === $action) {
                    $editor->record($values, $admin->getUserIdentifier());
                    $this->addFlash('success', 'Personalização das páginas de erro salva e publicada.');

                    return $this->redirectToRoute('admin_error_pages_public_content', status: Response::HTTP_SEE_OTHER);
                }

                $preview = [] === $errors;
            } else {
                throw $this->createNotFoundException();
            }
        }

        $previewData = $preview
            ? $editor->resolveForStatus($previewStatus, ErrorPagePublicContent::LOCALE, $values)
            : null;

        return $this->render('admin/error_page_public_content/edit.html.twig', [
            'fields' => ErrorPagePublicContent::FIELDS,
            'values' => $values,
            'errors' => $errors,
            'preview' => $preview,
            'previewStatus' => $previewStatus,
            'previewCodes' => self::PREVIEW_CODES,
            'previewData' => $previewData,
            'history' => $editor->history(),
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    private function resolvePreviewStatus(int $candidate): int
    {
        return \in_array($candidate, self::PREVIEW_CODES, true) ? $candidate : 404;
    }
}
