<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\LoginInstitutionalSanitizer;
use App\Service\LoginPublicContent;
use App\Service\PublicContentStore;
use App\Service\PublicLayoutUploadHelper;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Edits institutional logo and rich side content for the public Core login page.
 */
#[IsGranted(User::ROLE_INSTITUTIONAL_CONTENT_EDITOR)]
final class LoginPublicContentController extends AbstractController
{
    private const IMAGE_DRAFT = 'login_public_image_draft';

    public function __construct(private readonly array $enabledLocales)
    {
    }

    #[Route('/admin/layout/login', name: 'admin_login_public_content', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        LoginPublicContent $loginContent,
        LoginInstitutionalSanitizer $sanitizer,
        PublicContentStore $store,
        #[CurrentUser] User $editor,
    ): Response {
        $locale = $request->query->getString('lang', LoginPublicContent::LOCALE);
        if (!in_array($locale, $this->enabledLocales, true)) {
            throw $this->createNotFoundException();
        }
        $returnParameters = LoginPublicContent::LOCALE === $locale ? [] : ['lang' => $locale];
        $values = $loginContent->resolve($locale);
        $errors = [];
        $preview = false;
        $draftId = '';

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('login_public_content', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $action = $request->request->getString('action');
            if ('restore' === $action) {
                if ('1' !== $request->request->getString('confirm_restore')) {
                    $errors['restore'] = 'Confirme a restauração dos padrões.';
                } else {
                    $store->record(LoginPublicContent::PAGE, $locale, null, $editor->getUserIdentifier());
                    $request->getSession()->remove(self::IMAGE_DRAFT);
                    $this->addFlash('success', 'Padrões do login restaurados.');

                    return $this->redirectToRoute('admin_login_public_content', $returnParameters, Response::HTTP_SEE_OTHER);
                }
            } elseif (in_array($action, ['preview', 'save'], true)) {
                $submitted = $request->request->all();
                $logoMode = ($submitted['logoMode'] ?? LoginPublicContent::LOGO_DEFAULT) === LoginPublicContent::LOGO_MUNICIPAL
                    ? LoginPublicContent::LOGO_MUNICIPAL
                    : LoginPublicContent::LOGO_DEFAULT;
                $values['logoMode'] = $logoMode;
                $values['showSideBlock'] = '1' === ($submitted['showSideBlock'] ?? '') ? '1' : '0';

                $sideTitle = PublicLayoutUploadHelper::readText($submitted['sideTitle'] ?? '', 140);
                if ('1' === $values['showSideBlock'] && null === $sideTitle) {
                    $errors['sideTitle'] = 'Informe um título com até 140 caracteres.';
                } else {
                    $values['sideTitle'] = $sideTitle ?? '';
                }

                $rawHtml = is_string($submitted['sideHtml'] ?? null) ? trim($submitted['sideHtml']) : '';
                if (mb_strlen($rawHtml) > 6000) {
                    $errors['sideHtml'] = 'O conteúdo institucional deve ter no máximo 6000 caracteres.';
                } elseif ($sanitizer->containsForbiddenMarkup($rawHtml)) {
                    $errors['sideHtml'] = 'Scripts, formulários, iframes e manipuladores de evento não são permitidos.';
                } else {
                    $sanitized = $sanitizer->sanitize($rawHtml);
                    if ('1' === $values['showSideBlock'] && '' === $sanitized) {
                        $errors['sideHtml'] = 'Informe o conteúdo institucional ou desative a exibição do bloco lateral.';
                    } else {
                        $values['sideHtml'] = $sanitized;
                    }
                }

                $draft = $request->getSession()->get(self::IMAGE_DRAFT, []);
                $submittedDraft = $submitted['imageDraft'] ?? '';
                if (is_string($submittedDraft) && '' !== $submittedDraft) {
                    if (($draft['id'] ?? null) === $submittedDraft && ($draft['locale'] ?? null) === $locale && ($draft['expires'] ?? 0) >= time()) {
                        $values['image'] = $draft['image'];
                        $draftId = $submittedDraft;
                    } else {
                        $errors['image'] = 'A prévia da imagem expirou. Selecione o arquivo novamente.';
                    }
                }

                $upload = $request->files->get('image');
                if ('1' === ($submitted['removeImage'] ?? '')) {
                    $values['image'] = '';
                    $values['logoMode'] = LoginPublicContent::LOGO_DEFAULT;
                } elseif (null !== $upload) {
                    $image = PublicLayoutUploadHelper::readImage($upload);
                    if (null === $image) {
                        $errors['image'] = 'Envie PNG, JPEG ou WebP com até 1 MB e dimensões de até 2048 × 2048.';
                    } else {
                        $values['image'] = $image;
                        $values['logoMode'] = LoginPublicContent::LOGO_MUNICIPAL;
                    }
                }

                if (LoginPublicContent::LOGO_MUNICIPAL === $values['logoMode'] && '' === $values['image']) {
                    $errors['image'] = 'Envie uma logo municipal antes de selecionar o modo municipal.';
                }

                $rawAlt = $submitted['imageAlt'] ?? '';
                $values['imageAlt'] = PublicLayoutUploadHelper::readText($rawAlt, 180) ?? '';
                if (LoginPublicContent::LOGO_MUNICIPAL === $values['logoMode'] && '' === $values['imageAlt']) {
                    $errors['imageAlt'] = 'Informe uma descrição alternativa para a logo municipal (até 180 caracteres).';
                } elseif ('' === $values['imageAlt']) {
                    $values['imageAlt'] = 'Logo VEREDAS';
                }

                if ([] === $errors && 'save' === $action) {
                    $store->record(LoginPublicContent::PAGE, $locale, $values, $editor->getUserIdentifier());
                    $request->getSession()->remove(self::IMAGE_DRAFT);
                    $this->addFlash('success', 'Layout do login publicado.');

                    return $this->redirectToRoute('admin_login_public_content', $returnParameters, Response::HTTP_SEE_OTHER);
                }

                if (null !== $upload || '1' === ($submitted['removeImage'] ?? '')) {
                    $draftId = bin2hex(random_bytes(18));
                    $request->getSession()->set(self::IMAGE_DRAFT, [
                        'id' => $draftId, 'locale' => $locale, 'image' => $values['image'], 'expires' => time() + 1800,
                    ]);
                }
                $preview = [] === $errors;
            } else {
                throw $this->createNotFoundException();
            }
        }

        return $this->render('admin/blog_public_content/login.html.twig', [
            'content' => $values,
            'locale' => $locale,
            'locales' => $this->enabledLocales,
            'errors' => $errors,
            'draftId' => $draftId,
            'preview' => $preview,
            'history' => $store->history(LoginPublicContent::PAGE, $locale),
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY, headers: ['Cache-Control' => 'private, no-store']));
    }
}
