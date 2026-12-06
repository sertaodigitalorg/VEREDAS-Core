<?php

namespace App\Controller\Admin;

use App\Entity\Operations\DriverLoginBranding;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class DriverLoginBrandingController extends AbstractController
{
    #[Route('/admin/driver-login-branding', name: 'admin_driver_login_branding', defaults: ['logoId' => DriverLoginBranding::DRIVER_ID], methods: ['GET', 'POST'])]
    #[Route('/admin/supervisor-login-branding', name: 'admin_supervisor_login_branding', defaults: ['logoId' => DriverLoginBranding::SUPERVISOR_ID], methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function configure(Request $request, EntityManagerInterface $entityManager, int $logoId): Response
    {
        $isSupervisor = DriverLoginBranding::SUPERVISOR_ID === $logoId;
        $adminRoute = $isSupervisor ? 'admin_supervisor_login_branding' : 'admin_driver_login_branding';
        $csrfTokenId = 'login_branding_'.$logoId;

        if ($request->isMethod('GET')) {
            return $this->render('admin/driver_login_branding/index.html.twig', [
                'hasLogo' => null !== $entityManager->find(DriverLoginBranding::class, $logoId),
                'profile' => $isSupervisor ? 'supervisor' : 'motorista',
                'imageRoute' => $isSupervisor ? 'supervisor_login_logo' : 'driver_login_logo',
                'csrfTokenId' => $csrfTokenId,
            ]);
        }

        if (!$this->isCsrfTokenValid($csrfTokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Token inválido.');
        }

        $image = $request->files->get('logo');
        if (!$image instanceof UploadedFile || !$image->isValid() || $image->getSize() > 2 * 1024 * 1024) {
            $this->addFlash('danger', 'Selecione uma imagem de até 2 MB.');

            return $this->redirectToRoute($adminRoute, status: Response::HTTP_SEE_OTHER);
        }

        $contents = $image->getContent();
        $dimensions = @getimagesizefromstring($contents);
        $mimeType = $dimensions['mime'] ?? null;
        if (!in_array($mimeType, ['image/png', 'image/jpeg', 'image/webp'], true)
            || $dimensions[0] > 4096 || $dimensions[1] > 4096
        ) {
            $this->addFlash('danger', 'Envie uma imagem PNG, JPEG ou WebP de até 4096 × 4096 pixels.');

            return $this->redirectToRoute($adminRoute, status: Response::HTTP_SEE_OTHER);
        }

        $entityManager->getConnection()->executeStatement(
            'INSERT INTO operations_driver_login_branding (id, mime_type, image_base64)
             VALUES (:id, :mime, :image)
             ON CONFLICT (id) DO UPDATE SET mime_type = excluded.mime_type, image_base64 = excluded.image_base64',
            ['id' => $logoId, 'mime' => $mimeType, 'image' => base64_encode($contents)],
        );
        $this->addFlash('success', 'Logo do login atualizada.');

        return $this->redirectToRoute($adminRoute, status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/driver-login/logo', name: 'driver_login_logo', defaults: ['logoId' => DriverLoginBranding::DRIVER_ID], methods: ['GET'])]
    #[Route('/supervisor-login/logo', name: 'supervisor_login_logo', defaults: ['logoId' => DriverLoginBranding::SUPERVISOR_ID], methods: ['GET'])]
    public function image(EntityManagerInterface $entityManager, int $logoId): Response
    {
        $branding = $entityManager->find(DriverLoginBranding::class, $logoId);
        $contents = $branding ? base64_decode($branding->imageBase64, true) : false;
        if (false === $contents) {
            return new Response(status: Response::HTTP_NOT_FOUND, headers: ['Cache-Control' => 'no-store']);
        }

        return new Response($contents, headers: [
            'Content-Type' => $branding->mimeType,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
