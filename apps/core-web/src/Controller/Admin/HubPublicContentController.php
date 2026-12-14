<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Service\HubPublicContent;
use App\Service\PublicContentStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_INSTITUTIONAL_CONTENT_EDITOR)]
final class HubPublicContentController extends AbstractController
{
    private const IMAGE_DRAFT = 'hub_public_image_draft';

    public function __construct(private readonly array $enabledLocales)
    {
    }

    #[Route('/admin/layout/hub', name: 'admin_hub_public_content', methods: ['GET', 'POST'])]
    public function edit(Request $request, HubPublicContent $hub, PublicContentStore $store, #[CurrentUser] User $editor): Response
    {
        $locale = $request->query->getString('lang', HubPublicContent::LOCALE);
        if (!in_array($locale, $this->enabledLocales, true)) {
            throw $this->createNotFoundException();
        }
        $returnParameters = HubPublicContent::LOCALE === $locale ? [] : ['lang' => $locale];
        $values = $hub->resolve($locale);
        $groups = $hub->groups();
        $errors = [];
        $preview = false;
        $draftId = '';
        $orders = ['sectionOrder' => array_keys(HubPublicContent::SECTIONS)];
        foreach (HubPublicContent::SECTIONS as $key => $section) {
            $orders[$key.'Order'] = array_keys($section['cards']);
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('hub_public_content', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $action = $request->request->getString('action');
            if ('restore' === $action) {
                if ('1' !== $request->request->getString('confirm_restore')) {
                    $errors['restore'] = 'Confirme a restauração dos padrões.';
                } else {
                    $store->record(HubPublicContent::PAGE, $locale, null, $editor->getUserIdentifier());
                    $request->getSession()->remove(self::IMAGE_DRAFT);
                    $this->addFlash('success', 'Padrões do Hub restaurados.');

                    return $this->redirectToRoute('admin_hub_public_content', $returnParameters, Response::HTTP_SEE_OTHER);
                }
            } elseif (in_array($action, ['preview', 'save'], true)) {
                $submitted = $request->request->all();
                foreach ($groups as $fields) {
                    foreach ($fields as $key => [$label, $max]) {
                        $values[$key] = self::readText($submitted[$key] ?? null, $max) ?? '';
                        if ('' === $values[$key]) {
                            $errors[$key] = sprintf('Informe %s com até %d caracteres válidos.', mb_strtolower($label), $max);
                        }
                    }
                }

                foreach ($orders as $field => $keys) {
                    $positions = [];
                    foreach ($keys as $key) {
                        $position = $submitted[$key.'Position'] ?? null;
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
                foreach (HubPublicContent::SECTIONS as $section) {
                    foreach (array_keys($section['cards']) as $key) {
                        $values[$key.'Visible'] = '1' === ($submitted[$key.'Visible'] ?? '') ? '1' : '0';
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
                    unset($errors['image']);
                    if (null !== $upload) {
                        $errors['image'] = 'Escolha enviar uma imagem ou remover a imagem atual.';
                    }
                } elseif (null !== $upload) {
                    $image = self::readImage($upload);
                    if (null === $image) {
                        $errors['image'] = 'Envie PNG, JPEG ou WebP com até 1 MB e dimensões de até 2048 × 2048.';
                    } else {
                        $values['image'] = $image;
                        unset($errors['image']);
                    }
                }
                $rawAlt = $submitted['imageAlt'] ?? '';
                $values['imageAlt'] = '' === $values['image'] ? '' : (self::readText($rawAlt, 180) ?? '');
                if ('' !== $values['image'] && '' === $values['imageAlt']) {
                    $errors['imageAlt'] = 'Informe uma descrição da imagem com até 180 caracteres.';
                }

                if ([] === $errors && 'save' === $action) {
                    $store->record(HubPublicContent::PAGE, $locale, $values, $editor->getUserIdentifier());
                    $request->getSession()->remove(self::IMAGE_DRAFT);
                    $this->addFlash('success', 'Conteúdo do Hub publicado.');

                    return $this->redirectToRoute('admin_hub_public_content', $returnParameters, Response::HTTP_SEE_OTHER);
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

        return $this->render('admin/blog_public_content/hub.html.twig', [
            'content' => $values,
            'locale' => $locale,
            'locales' => $this->enabledLocales,
            'groups' => $groups,
            'definitions' => HubPublicContent::SECTIONS,
            'errors' => $errors,
            'draftId' => $draftId,
            'preview' => $preview,
            'sections' => $preview ? $hub->present($values) : [],
            'history' => $store->history(HubPublicContent::PAGE, $locale),
        ], new Response(status: [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY, headers: ['Cache-Control' => 'private, no-store']));
    }

    private static function readText(mixed $raw, int $max): ?string
    {
        if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8')) {
            return null;
        }
        $text = trim($raw);

        return '' !== $text && mb_strlen($text) <= $max && !preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text) ? $text : null;
    }

    private static function readImage(mixed $upload): ?string
    {
        if (!$upload instanceof UploadedFile || !$upload->isValid() || $upload->getSize() > 1024 * 1024) {
            return null;
        }

        $bytes = $upload->getContent();
        $dimensions = @getimagesizefromstring($bytes);
        if (false === $dimensions || !in_array($dimensions['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)
            || $dimensions[0] < 1 || $dimensions[1] < 1 || $dimensions[0] > 2048 || $dimensions[1] > 2048
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $dimensions['mime']
        ) {
            return null;
        }

        return 'data:'.$dimensions['mime'].';base64,'.base64_encode($bytes);
    }
}
