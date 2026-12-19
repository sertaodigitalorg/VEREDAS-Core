<?php

namespace App\Service;

/**
 * Shared configurable layout service for public module pages (Education, Health, and future modules).
 */
final class ModulePublicContent
{
    public const LOCALE = 'pt_BR';

    /** @var list<string> */
    public const CENTER_SECTIONS = ['journey', 'notices', 'channels'];

    /** @var list<string> */
    public const SIDEBAR_CARDS = ['related', 'infoPrimary', 'infoSecondary'];

    /**
     * @var array<string, array{
     *   pageKey: string,
     *   label: string,
     *   eyebrow: string,
     *   title: string,
     *   description: string,
     *   journeyLabel: string,
     *   journeyHeading: string,
     *   steps: list<string>,
     *   noticesLabel: string,
     *   noticesHeading: string,
     *   noticesEmpty: string,
     *   channelsLabel: string,
     *   channelsHeading: string,
     *   channelsDescription: string,
     *   cards: array<string, array{0: string, 1: string, 2: string, 3: string}>,
     *   relatedLabel: string,
     *   relatedHeading: string,
     *   relatedHubLabel: string,
     *   relatedAdminLabel: string,
     *   relatedAdminRoute: string,
     *   relatedAdminIcon: string,
     *   infoPrimaryTitle: string,
     *   infoPrimaryText: string,
     *   infoSecondaryTitle: string,
     *   infoSecondaryText: string
     * }>
     */
    public const MODULES = [
        'education' => [
            'pageKey' => 'module_education',
            'label' => 'Educação',
            'eyebrow' => 'Modulo publico',
            'title' => 'Modulo Educacao',
            'description' => 'Canal publico para orientar jornadas escolares, comunicacao com familias e operacao de transporte.',
            'journeyLabel' => 'Fluxo recomendado',
            'journeyHeading' => 'Jornada operacional da educacao',
            'steps' => [
                'Organizar alunos, responsaveis, turmas e unidades escolares.',
                'Planejar linhas, paradas e vinculos de transporte para cada estudante.',
                'Executar acompanhamento diario da operacao com motorista e supervisor.',
                'Consolidar comunicados, ocorrencias e evidencias para gestao municipal.',
            ],
            'noticesLabel' => 'Comunicacao do modulo',
            'noticesHeading' => 'Avisos recentes da educacao',
            'noticesEmpty' => 'Nenhum aviso recente de educacao foi publicado no mural.',
            'channelsLabel' => 'Acessos publicos e operacionais',
            'channelsHeading' => 'PWAs e canais de informacao',
            'channelsDescription' => 'O portal do aluno e os canais de operacao em campo ficam centralizados aqui.',
            'cards' => [
                'student' => ['Portal do aluno', 'Canal Angular no VEREDAS-PWA para alunos e responsaveis acompanharem informacoes publicadas.', 'Abrir canal', 'tabler:world'],
                'driver' => ['PWA do motorista', 'Acesso operacional para entrar na PWA do motorista e executar a rota em campo.', 'Acessar PWA Motorista', 'tabler:users-group'],
                'supervisor' => ['PWA Supervisor', 'Acesso para solicitar cadastro ou entrar na PWA Supervisor.', 'Acessar PWA Supervisor', 'tabler:user-check'],
            ],
            'relatedLabel' => 'Acessos',
            'relatedHeading' => 'Entradas relacionadas',
            'relatedHubLabel' => 'Voltar ao hub de modulos',
            'relatedAdminLabel' => 'Ir para hub interno de educacao',
            'relatedAdminRoute' => 'admin_education_hub',
            'relatedAdminIcon' => 'tabler:school',
            'infoPrimaryTitle' => 'Orientação às famílias',
            'infoPrimaryText' => 'Consulte linhas, paradas e comunicados atualizados da rede municipal de ensino.',
            'infoSecondaryTitle' => 'Sobre o Core Web',
            'infoSecondaryText' => 'Plataforma pública do VEREDAS para gestão integrada do transporte escolar e apoio operacional.',
        ],
        'health' => [
            'pageKey' => 'module_health',
            'label' => 'Saúde',
            'eyebrow' => 'Modulo publico',
            'title' => 'Modulo Saude',
            'description' => 'Canal publico para orientar o fluxo de atendimento, transporte sanitario e comunicacao entre equipes.',
            'journeyLabel' => 'Fluxo recomendado',
            'journeyHeading' => 'Jornada operacional da saude',
            'steps' => [
                'Receber demanda e classificar prioridade do atendimento.',
                'Organizar paciente, equipe e unidade de referencia.',
                'Planejar deslocamento assistencial quando houver transporte sanitario.',
                'Acompanhar a execucao e registrar ocorrencias para auditoria.',
            ],
            'noticesLabel' => 'Comunicacao do modulo',
            'noticesHeading' => 'Avisos recentes da saude',
            'noticesEmpty' => 'Nenhum aviso recente de saude foi publicado no mural.',
            'channelsLabel' => 'Acessos publicos e operacionais',
            'channelsHeading' => 'PWAs e canais de informacao',
            'channelsDescription' => 'Canais publicos e operacionais da saude, incluindo uso em campo.',
            'cards' => [
                'patient' => ['Portal de atendimento', 'Canal de informacoes para acompanhamento de jornadas assistenciais e comunicados da saude.', 'Abrir canal', 'tabler:world'],
                'driver' => ['PWA do motorista', 'Acesso operacional para deslocamentos assistenciais e transporte sanitario.', 'Acessar PWA Motorista', 'tabler:users-group'],
                'supervisor' => ['PWA Supervisor', 'Acesso para solicitar cadastro ou entrar na PWA Supervisor.', 'Acessar PWA Supervisor', 'tabler:user-check'],
            ],
            'relatedLabel' => 'Acessos',
            'relatedHeading' => 'Entradas relacionadas',
            'relatedHubLabel' => 'Voltar ao hub de modulos',
            'relatedAdminLabel' => 'Ir para hub interno de saude',
            'relatedAdminRoute' => 'admin_health_hub',
            'relatedAdminIcon' => 'tabler:stethoscope',
            'infoPrimaryTitle' => 'Orientação ao atendimento',
            'infoPrimaryText' => 'Acompanhe comunicados de transporte sanitário e orientações das unidades de saúde.',
            'infoSecondaryTitle' => 'Sobre o Core Web',
            'infoSecondaryText' => 'Plataforma pública do VEREDAS para coordenação assistencial, transporte sanitário e auditoria.',
        ],
    ];

    public function __construct(
        private readonly PublicContentStore $store,
        private readonly PublicChannelUrlResolver $urls,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(string $module): array
    {
        if (!isset(self::MODULES[$module])) {
            throw new \InvalidArgumentException(sprintf('Modulo "%s" nao encontrado.', $module));
        }

        return self::MODULES[$module];
    }

    /**
     * @return array<string, array<string, array{0: string, 1: int, 2: string}>>
     */
    public function groups(string $module): array
    {
        $def = $this->definition($module);

        $groups = [
            'Cabeçalho' => [
                'eyebrow' => ['Identificação', 80, $def['eyebrow']],
                'title' => ['Título', 140, $def['title']],
                'description' => ['Descrição', 1000, $def['description']],
            ],
            'Jornada operacional' => [
                'journeyLabel' => ['Identificação da seção', 80, $def['journeyLabel']],
                'journeyHeading' => ['Título da seção', 140, $def['journeyHeading']],
                'step1' => ['Etapa 1', 240, $def['steps'][0]],
                'step2' => ['Etapa 2', 240, $def['steps'][1]],
                'step3' => ['Etapa 3', 240, $def['steps'][2]],
                'step4' => ['Etapa 4', 240, $def['steps'][3]],
            ],
            'Avisos recentes' => [
                'noticesLabel' => ['Identificação da seção', 80, $def['noticesLabel']],
                'noticesHeading' => ['Título da seção', 140, $def['noticesHeading']],
                'noticesEmpty' => ['Mensagem sem avisos', 240, $def['noticesEmpty']],
            ],
            'PWAs e canais de informação' => [
                'channelsLabel' => ['Identificação da seção', 80, $def['channelsLabel']],
                'channelsHeading' => ['Título da seção', 140, $def['channelsHeading']],
                'channelsDescription' => ['Descrição da seção', 1000, $def['channelsDescription']],
            ],
            'Lateral direita — Entradas relacionadas e caixas institucionais' => [
                'relatedLabel' => ['Identificação de entradas', 80, $def['relatedLabel']],
                'relatedHeading' => ['Título de entradas', 140, $def['relatedHeading']],
                'relatedHubLabel' => ['Rótulo voltar ao Hub', 100, $def['relatedHubLabel']],
                'relatedAdminLabel' => ['Rótulo hub interno', 100, $def['relatedAdminLabel']],
                'infoPrimaryTitle' => ['Título da caixa institucional 1', 140, $def['infoPrimaryTitle']],
                'infoPrimaryText' => ['Texto da caixa institucional 1', 2000, $def['infoPrimaryText']],
                'infoSecondaryTitle' => ['Título da caixa institucional 2', 140, $def['infoSecondaryTitle']],
                'infoSecondaryText' => ['Texto da caixa institucional 2', 2000, $def['infoSecondaryText']],
            ],
        ];

        foreach ($def['cards'] as $cardKey => [$cardTitle, $cardDesc, $cardAction]) {
            $groups['Cartão — '.$cardTitle] = [
                $cardKey.'Title' => ['Título do cartão', 140, $cardTitle],
                $cardKey.'Description' => ['Descrição do cartão', 1000, $cardDesc],
                $cardKey.'Action' => ['Rótulo da ação', 100, $cardAction],
            ];
        }

        return $groups;
    }

    /**
     * @return array<string, string>
     */
    public function resolve(string $module, string $locale): array
    {
        $def = $this->definition($module);
        $defaults = [
            'image' => '',
            'imageAlt' => '',
            'centerOrder' => implode(',', self::CENTER_SECTIONS),
            'sidebarOrder' => implode(',', self::SIDEBAR_CARDS),
            'channelsOrder' => implode(',', array_keys($def['cards'])),
        ];

        foreach ($this->groups($module) as $fields) {
            foreach ($fields as $key => $field) {
                $defaults[$key] = $field[2];
            }
        }
        foreach (array_keys($def['cards']) as $cardKey) {
            $defaults[$cardKey.'Visible'] = '1';
        }

        return $this->store->resolve($def['pageKey'], $locale, $defaults);
    }

    /**
     * @param array<string, string> $content
     *
     * @return array{
     *   centerOrder: list<string>,
     *   sidebarOrder: list<string>,
     *   steps: list<string>,
     *   channels: list<array{key: string, icon: string, url: ?string, title: string, description: string, action: string}>,
     *   relatedAdminRoute: string,
     *   relatedAdminIcon: string
     * }
     */
    public function present(string $module, array $content): array
    {
        $def = $this->definition($module);
        $channels = [];
        foreach (self::order($content['channelsOrder'], array_keys($def['cards'])) as $cardKey) {
            if ('1' !== ($content[$cardKey.'Visible'] ?? '1')) {
                continue;
            }
            [, , , $icon] = $def['cards'][$cardKey];
            $channels[] = [
                'key' => $cardKey,
                'icon' => $icon,
                'url' => $this->urls->resolve($cardKey),
                'title' => $content[$cardKey.'Title'],
                'description' => $content[$cardKey.'Description'],
                'action' => $content[$cardKey.'Action'],
            ];
        }

        return [
            'centerOrder' => self::order($content['centerOrder'], self::CENTER_SECTIONS),
            'sidebarOrder' => self::order($content['sidebarOrder'], self::SIDEBAR_CARDS),
            'steps' => [$content['step1'], $content['step2'], $content['step3'], $content['step4']],
            'channels' => $channels,
            'relatedAdminRoute' => $def['relatedAdminRoute'],
            'relatedAdminIcon' => $def['relatedAdminIcon'],
        ];
    }

    /**
     * @param list<string> $keys
     *
     * @return list<string>
     */
    private static function order(string $order, array $keys): array
    {
        $items = array_intersect(explode(',', $order), $keys);

        return array_values(array_unique([...$items, ...$keys]));
    }
}
