<?php

namespace App\Controller\Module;

use App\Service\HubPublicContent;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HubController extends AbstractController
{
    #[Route('/modules', name: 'modules_hub', methods: ['GET'])]
    public function index(Request $request, HubPublicContent $hub): Response
    {
        $content = $hub->resolve($request->getLocale());

        return $this->render('module/hub/index.html.twig', [
            'content' => $content,
            'sections' => $hub->present($content),
        ]);
    }
}
