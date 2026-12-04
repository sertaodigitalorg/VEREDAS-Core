<?php

namespace App\Api\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class PwaContextController extends ApiController
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private const PWA_CONTEXTS = [
        'motorista' => [
            'title' => 'PWA Motorista',
            'description' => 'Operacao de bordo com prioridade para o Edge e fallback no web.',
            'actions' => ['Iniciar viagem', 'Confirmar checklist', 'Abrir navegacao', 'Ver alertas criticos'],
            'capabilities' => ['viagem', 'checklist', 'alertas', 'sincronizacao'],
        ],
        'monitor' => [
            'title' => 'PWA Supervisor',
            'description' => 'Supervisao de bordo com leitura local prioritária e fallback web.',
            'actions' => ['Validar presenca', 'Registrar ocorrencia', 'Verificar alertas', 'Confirmar desembarque'],
            'capabilities' => ['presenca', 'ocorrencias', 'alertas', 'sincronizacao'],
        ],
        'aluno' => [
            'title' => 'PWA Aluno',
            'description' => 'Acompanhamento do aluno e da familia quando o Edge nao estiver disponivel.',
            'actions' => ['Consultar atendimento', 'Ver comunicados', 'Acompanhar transporte', 'Abrir portal web'],
            'capabilities' => ['atendimento', 'comunicados', 'transporte', 'portal-web'],
        ],
        'paciente' => [
            'title' => 'PWA Paciente',
            'description' => 'Canal de saude para pacientes com foco em atendimento e transporte sanitario.',
            'actions' => ['Consultar agenda', 'Abrir triagem', 'Ver historico', 'Acessar unidade'],
            'capabilities' => ['agenda', 'triagem', 'historico', 'transporte-sanitario'],
        ],
    ];

    #[Route('/api/v1/pwa/hub', name: 'api_pwa_hub', methods: ['GET', 'OPTIONS'])]
    public function hub(Request $request): JsonResponse
    {
        if ('OPTIONS' === $request->getMethod()) {
            return $this->apiResponse([], 204);
        }

        $items = [];

        foreach (self::PWA_CONTEXTS as $role => $context) {
            $items[] = [
                'role' => $role,
                'title' => $context['title'],
                'description' => $context['description'],
                'webContext' => sprintf('http://localhost:8000/api/v1/pwa/context/%s', $role),
                'edgeContext' => 'http://localhost:9080/api/v1/context',
                'priority' => ['edge', 'web'],
            ];
        }

        return $this->apiResponse([
            'source' => 'web',
            'name' => 'VEREDAS-PWA',
            'strategy' => 'edge-first-web-fallback',
            'items' => $items,
            'updatedAt' => (new \DateTimeImmutable())->format(DATE_ATOM),
        ]);
    }

    #[Route('/api/v1/pwa/context/{role}', name: 'api_pwa_context', methods: ['GET', 'OPTIONS'])]
    public function context(Request $request, string $role): JsonResponse
    {
        if ('OPTIONS' === $request->getMethod()) {
            return $this->apiResponse([], 204);
        }

        if (!isset(self::PWA_CONTEXTS[$role])) {
            return $this->apiResponse([
                'error' => 'not_found',
                'message' => 'PWA solicitada nao existe.',
            ], 404);
        }

        $context = self::PWA_CONTEXTS[$role];

        return $this->apiResponse([
            'source' => 'web',
            'role' => $role,
            'title' => $context['title'],
            'description' => $context['description'],
            'strategy' => 'edge-first-web-fallback',
            'priority' => ['edge', 'web'],
            'edge' => [
                'health' => 'http://localhost:9080/health',
                'context' => 'http://localhost:9080/api/v1/context',
                'priority' => true,
            ],
            'web' => [
                'health' => 'http://localhost:8000/health',
                'context' => sprintf('http://localhost:8000/api/v1/pwa/context/%s', $role),
                'login' => 'http://localhost:8000/pt_BR/login',
                'portalAluno' => 'http://localhost:4401',
            ],
            'sync' => [
                'mode' => 'web-fallback',
                'target' => 'http://localhost:8000/api/v1/sync',
            ],
            'actions' => $context['actions'],
            'capabilities' => $context['capabilities'],
            'updatedAt' => (new \DateTimeImmutable())->format(DATE_ATOM),
        ]);
    }
}