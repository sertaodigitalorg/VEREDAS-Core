<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\ModulePublicContent;
use App\Service\PublicContentStore;
use App\Service\PublicLayoutUploadHelper;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Configures public module pages independently by module and locale.
 */
#[IsGranted(User::ROLE_INSTITUTIONAL_CONTENT_EDITOR)]
final class ModulePublicContentController extends AbstractController
{
    private const IMAGE_DRAFT = 'module_public_image_draft';

    public function __construct(private readonly array $enabledLocales)
    {
    }

    #[Route('/admin/layout/modulos/{module}', name: 'admin_module_public_content', requirements: ['module' => 'education|health'], defaults: ['module' => 'education'], methods: ['GET', 'POST'])]
    public function edit(
        string $module,
        Request $request,
        ModulePublicContent $moduleContent,
        PublicContentStore $store,
        #[CurrentUser] User $editor,
    ): Response {
        $definition = $moduleContent->definition($module);
        $locale = $request->query->getString('lang', ModulePublicContent::LOCALE);
        if (!in_array($locale, $this->enabledLocales, true)) {
            throw $this->createNotFoundException();
        }

        $returnParameters = ['module' => $module] + (ModulePublicContent::LOCALE === $locale ? [] : ['lang' => $locale]);
        $values = $moduleContent->resolve($module, $locale);
        $groups = $moduleContent->groups($module);
        $errors = [];
        $preview = false;
        $draftId = '';
        $orders = [
            'centerOrder' => ModulePublicContent::CENTER_SECTIONS,
            'sidebarOrder' => ModulePublicContent::SIDEBAR_CARDS,
            'channelsOrder' => array_keys($definition['cards']),
        ];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('module_public_content_'.$module, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $action = $request->request->getString('action');
            if ('restore' === $action) {
                if ('1' !== $request->request->getString('confirm_restore')) {
                    $errors['restore'] = 'Confirme a restauração dos padrões.';
                } else {
                    $store->record($definition['pageKey'], $locale, null, $editor->getUserIdentifier());
                    $request->getSession()->remove(self::IMAGE_DRAFT.'_'.$module);
                    $this->addFlash('success', sprintf('Padrões do módulo %s restaurados.', $definition['label']));

                    return $this->redirectToRoute('admin_module_public_content', $returnParameters, Response::HTTP_SEE_OTHER);
                }
            } elseif (in_array($action, ['preview', 'save'], true)) {
                $submitted = $request->request->all();
                foreach ($groups as $fields) {
                    foreach ($fields as $key => [$label, $max]) {
                        $values[$key] = PublicLayoutUploadHelper::readText($submitted[$key] ?? null, $max) ?? '';
                        if ('' === $values[$key]) {
                            $errors[$key] = sprintf('Informe %s com até %d caracteres válidos.', mb_strtolower($label), $max);
                        }
                    }
                }

                foreach ($orders as $field => $keys) {
                    $positions = [];
                    foreach ($keys as $key) {
                        $position = $submitted[$field.'_'.$key.'Position'] ?? null;
                        if (!is_string($position) || !ctype_digit($position) || (string) (int) $position !== $position
                            || (int) $position < 1 || (int) $position > count($keys) || isset($positions[$position])
                        ) {
                            $errors[$field] = 'Escolha posições diferentes dentro deste grupo.';
                            break;
                        }
                        $positions[$position] = $key;
                    }
                    if (!isset($errors[$field])) {
                        ksort($positions);
                        $values[$field] = implode(',', $positions);
                    }
                }

                foreach (array_keys($definition['cards']) as $cardKey) {
                    $values[$cardKey.'Visible'] = '1' === ($submitted[$cardKey.'Visible'] ?? '') ? '1' : '0';
                }

                $draftKey = self::IMAGE_DRAFT.'_'.$module;
                $draft = $request->getSession()->get($draftKey, []);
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
                    unset($errors['image']);
                    if (null !== $upload) {
                        $errors['image'] = 'Escolha enviar uma imagem ou remover a imagem atual.';
                    }
                } elseif (null !== $upload) {
                    $image = PublicLayoutUploadHelper::readImage($upload);
                    if (null === $image) {
                        $errors['image'] = 'Envie PNG, JPEG ou WebP com até 1 MB e dimensões de até 2048 × 2048.';
                    } else {
                        $values['image'] = $image;
                        unset($errors['image']);
                    }
                }

                $rawAlt = $submitted['imageAlt'] ?? '';
                $values['imageAlt'] = '' === $values['image'] ? '' : (PublicLayoutUploadHelper::readText($rawAlt, 180) ?? '');
                if ('' !== $values['image'] && '' === $values['imageAlt']) {
                    $errors['imageAlt'] = 'Informe uma descrição da imagem com até 180 caracteres.';
                }

                if ([] === $errors && 'save' === $action) {
                    $store->record($definition['pageKey'], $locale, $values, $editor->getUserIdentifier());
                    $request->getSession()->remove($draftKey);
                    $this->addFlash('success', sprintf('Layout do módulo %s publicado.', $definition['label']));

                    return $this->redirectToRoute('admin_module_public_content', $returnParameters, Response::HTTP_SEE_OTHER);
                }

                if (null !== $upload || '1' === ($submitted['removeImage'] ?? '')) {
                    $draftId = bin2hex(random_bytes(18));
                    $request->getSession()->set($draftKey, [
                        'id' => $draftId, 'locale' => $locale, 'image' => $values['image'], 'expires' => time() + 1800,
                    ]);
                }
                $preview = [] === $errors;
            } else {
                throw $this->createNotFoundException();
            }
        }

        return $this->render('admin/blog_public_content/module.html.twig', [
            'moduleKey' => $module,
            'modules' => ModulePublicContent::MODULES,
            'definition' => $definition,
            'content' => $values,
            'locale' => $locale,
            'locales' => $this->enabledLocales,
            'groups' => $groups,
            'errors' => $errors,
            'draftId' => $draftId,
            'preview' => $preview,
            'presented' => $preview ? $moduleContent->present($module, $values) : null,
            'history' => $store->history($definition['pageKey'], $locale),
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY, headers: ['Cache-Control' => 'private, no-store']));
    }
}
