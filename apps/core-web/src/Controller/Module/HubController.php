<?php

namespace App\Controller\Module;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HubController extends AbstractController
{
    public function __construct(private readonly string $managerPwaOrigin)
    {
    }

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
                'description' => 'Canal Angular publico no repositorio VEREDAS-PWA para alunos e responsaveis.',
                'url' => 'http://localhost:4401',
                'icon' => 'tabler:world',
            ],
            [
                'title' => 'PWA do motorista',
                'description' => 'Acesso operacional para entrar na PWA do motorista e executar a rota em campo.',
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
            [
                'title' => 'Portal do Gestor',
                'description' => 'Monitoramento e aprovação de acessos de motoristas e supervisores.',
                'url' => $this->managerPwaOrigin,
                'buttonLabel' => 'Acessar Portal do Gestor',
                'icon' => 'tabler:users',
            ],
        ];

        return $this->render('module/hub/index.html.twig', [
            'modules' => $modules,
            'publicChannels' => $publicChannels,
        ]);
    }
}
