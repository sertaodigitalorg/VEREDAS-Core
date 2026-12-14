<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\BlogPublicContent;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_INSTITUTIONAL_CONTENT_EDITOR)]
final class BlogPublicContentController extends AbstractController
{
    #[Route('/admin/layout/mural', name: 'admin_blog_public_content', methods: ['GET', 'POST'])]
    public function edit(Request $request, BlogPublicContent $editor, #[CurrentUser] User $admin): Response
    {
        $values = $editor->resolve(BlogPublicContent::LOCALE);
        $errors = [];
        $preview = false;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('blog_public_content', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $action = $request->request->getString('action');
            if ('restore' === $action) {
                if ('1' !== $request->request->getString('confirm_restore')) {
                    $errors['restore'] = 'Confirme que deseja restaurar os textos padrão.';
                } else {
                    $editor->record(null, $admin->getUserIdentifier());
                    $this->addFlash('success', 'Textos padrão restaurados.');

                    return $this->redirectToRoute('admin_blog_public_content', status: Response::HTTP_SEE_OTHER);
                }
            } elseif (in_array($action, ['preview', 'save'], true)) {
                $submitted = $request->request->all();
                foreach (BlogPublicContent::FIELDS as $key => [$label, $max]) {
                    $raw = $submitted[$key] ?? null;
                    $value = is_string($raw) && mb_check_encoding($raw, 'UTF-8') ? trim($raw) : '';
                    $values[$key] = $value;
                    if ('' === $value || mb_strlen($value) > $max || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
                        $errors[$key] = sprintf('Informe %s com até %d caracteres válidos.', mb_strtolower($label), $max);
                    }
                }
                if ([] === $errors && 'save' === $action) {
                    $editor->record($values, $admin->getUserIdentifier());
                    $this->addFlash('success', 'Conteúdo do mural publicado.');

                    return $this->redirectToRoute('admin_blog_public_content', status: Response::HTTP_SEE_OTHER);
                }
                $preview = [] === $errors;
            } else {
                throw $this->createNotFoundException();
            }
        }

        return $this->render('admin/blog_public_content/edit.html.twig', [
            'fields' => BlogPublicContent::FIELDS,
            'values' => $values,
            'errors' => $errors,
            'preview' => $preview,
            'history' => $editor->history(),
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
