<?php

namespace App\Controller\Module;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HubController extends AbstractController
{
    #[Route('/modules', name: 'modules_hub', methods: ['GET'])]
    public function index(): Response
    {
        $modules = [
            [
                'title' => 'Educacao',
                'description' => 'Fluxo de transporte escolar com acompanhamento de alunos, responsaveis, linhas e ocorrencias.',
                'route' => 'module_education_index',
                'icon' => 'tabler:school',
            ],
            [
                'title' => 'Saude',
                'description' => 'Atendimento e transporte sanitario com organizacao de pacientes, agendas e equipes de apoio.',
                'route' => 'module_health_index',
                'icon' => 'tabler:stethoscope',
            ],
        ];

        $publicChannels = [
            [
                'title' => 'Portal do aluno',
                'description' => 'Canal web para alunos e responsaveis acompanharem informacoes publicadas pelo municipio.',
                'url' => 'http://localhost:4200',
                'icon' => 'tabler:world',
            ],
            [
                'title' => 'PWA do motorista',
                'description' => 'Acesso operacional para execucao da rota em campo. URL definida pela stack Edge.',
                'url' => null,
                'icon' => 'tabler:steering-wheel',
            ],
            [
                'title' => 'PWA de monitoramento',
                'description' => 'Canal para leitura de status da operacao, eventos e sincronizacao local.',
                'url' => null,
                'icon' => 'tabler:activity-heartbeat',
            ],
        ];

        return $this->render('module/hub/index.html.twig', [
            'modules' => $modules,
            'publicChannels' => $publicChannels,
        ]);
    }
}
