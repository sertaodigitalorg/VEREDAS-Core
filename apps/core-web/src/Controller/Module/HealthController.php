<?php

namespace App\Controller\Module;

use App\Repository\PostRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController extends AbstractController
{
    #[Route('/modules/health', name: 'module_health_index', methods: ['GET'])]
    public function __invoke(PostRepository $posts): Response
    {
        return $this->render('module/health/index.html.twig', [
            'module' => [
                'name' => 'Modulo Saude',
                'description' => 'Canal publico para orientar o fluxo de atendimento, transporte sanitario e comunicacao entre equipes.',
                'steps' => [
                    'Receber demanda e classificar prioridade do atendimento.',
                    'Organizar paciente, equipe e unidade de referencia.',
                    'Planejar deslocamento assistencial quando houver transporte sanitario.',
                    'Acompanhar a execucao e registrar ocorrencias para auditoria.',
                ],
            ],
            'publicChannels' => [
                [
                    'title' => 'Portal de atendimento',
                    'description' => 'Canal de informacoes para acompanhamento de jornadas assistenciais e comunicados da saude.',
                    'url' => null,
                    'icon' => 'tabler:world',
                ],
                [
                    'title' => 'PWA do motorista',
                    'description' => 'Acesso operacional para deslocamentos assistenciais e transporte sanitario.',
                    'url' => 'http://localhost:4402',
                    'buttonLabel' => 'Acessar PWA Motorista',
                    'icon' => 'tabler:steering-wheel',
                ],
                [
                    'title' => 'PWA Supervisor',
                    'description' => 'Acesso para solicitar cadastro ou entrar na PWA Supervisor.',
                    'url' => 'http://localhost:4403',
                    'buttonLabel' => 'Acessar PWA Supervisor',
                    'icon' => 'tabler:activity-heartbeat',
                ],
            ],
            'notices' => $posts->findBy([], ['publishedAt' => 'DESC'], 3),
        ]);
    }
}
