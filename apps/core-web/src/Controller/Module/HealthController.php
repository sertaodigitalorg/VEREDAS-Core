<?php

namespace App\Controller\Module;

use App\Repository\PostRepository;
use App\Service\ModulePublicContent;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController extends AbstractController
{
    #[Route('/modules/health', name: 'module_health_index', methods: ['GET'])]
    public function __invoke(Request $request, PostRepository $posts, ModulePublicContent $moduleContent): Response
    {
        $content = $moduleContent->resolve('health', $request->getLocale());

        return $this->render('module/health/index.html.twig', [
            'moduleContent' => $content,
            'presented' => $moduleContent->present('health', $content),
            'notices' => $posts->findBy([], ['publishedAt' => 'DESC'], 3),
        ]);
    }
}
