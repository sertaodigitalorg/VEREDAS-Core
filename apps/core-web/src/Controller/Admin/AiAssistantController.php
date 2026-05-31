<?php

namespace App\Controller\Admin;

use App\AI\OllamaClient;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/ai')]
#[IsGranted(User::ROLE_ADMIN)]
final class AiAssistantController extends AbstractController
{
    #[Route('/', name: 'admin_ai_index', methods: ['GET'])]
    public function index(
        OllamaClient $ollama,
        string $aiProvider,
        string $ollamaBaseUrl,
        string $ollamaModel,
        bool $aiAllowExternal,
    ): Response {
        return $this->render('admin/ai/index.html.twig', [
            'status' => $ollama->health(),
            'result' => null,
            'prompt' => '',
            'aiProvider' => $aiProvider,
            'ollamaBaseUrl' => $ollamaBaseUrl,
            'ollamaModel' => $ollamaModel,
            'aiAllowExternal' => $aiAllowExternal,
        ]);
    }

    #[Route('/ask', name: 'admin_ai_ask', methods: ['POST'])]
    public function ask(
        Request $request,
        OllamaClient $ollama,
        string $aiProvider,
        string $ollamaBaseUrl,
        string $ollamaModel,
        bool $aiAllowExternal,
    ): Response {
        if (!$this->isCsrfTokenValid('admin_ai_ask', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalido.');
        }

        $prompt = trim((string) $request->request->get('prompt', ''));

        if ('' === $prompt) {
            $this->addFlash('warning', 'Digite uma pergunta para consultar a IA embarcada.');

            return $this->redirectToRoute('admin_ai_index');
        }

        if (mb_strlen($prompt) > 4000) {
            $this->addFlash('warning', 'Pergunta muito longa. Limite de 4000 caracteres.');

            return $this->redirectToRoute('admin_ai_index');
        }

        $result = $ollama->ask($prompt);

        return $this->render('admin/ai/index.html.twig', [
            'status' => $ollama->health(),
            'result' => $result,
            'prompt' => $prompt,
            'aiProvider' => $aiProvider,
            'ollamaBaseUrl' => $ollamaBaseUrl,
            'ollamaModel' => $ollamaModel,
            'aiAllowExternal' => $aiAllowExternal,
        ]);
    }
}
