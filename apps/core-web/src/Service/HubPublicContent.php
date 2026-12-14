<?php

namespace App\Service;

final class HubPublicContent
{
    public const PAGE = 'modules_hub';
    public const LOCALE = 'pt_BR';
    public const SECTIONS = [
        'modules' => [
            'label' => 'Módulos disponíveis',
            'heading' => 'Escolha um módulo para entender o fluxo',
            'description' => 'Cada página apresenta objetivo, jornada e acessos relacionados ao domínio de política pública.',
            'cards' => [
                'education' => ['Educação', 'Fluxo de transporte escolar com acompanhamento de alunos, responsáveis, linhas e ocorrências.', 'Acessar módulo', 'tabler:school', 'module_education_index'],
                'health' => ['Saúde', 'Atendimento e transporte sanitário com organização de pacientes, agendas e equipes de apoio.', 'Acessar módulo', 'tabler:stethoscope', 'module_health_index'],
            ],
        ],
        'channels' => [
            'label' => 'Acessos públicos e operacionais',
            'heading' => 'PWAs e canais de informação',
            'description' => 'Links para uso externo e operacional. A disponibilidade depende da configuração do ambiente.',
            'cards' => [
                'student' => ['Portal do Aluno', 'Informações de transporte escolar para alunos e responsáveis.', 'Abrir canal', 'tabler:world', null],
                'driver' => ['PWA do Motorista', 'Acesso operacional para executar a rota em campo.', 'Acessar PWA Motorista', 'tabler:steering-wheel', null],
                'supervisor' => ['PWA Supervisor', 'Solicite cadastro ou entre na PWA Supervisor.', 'Acessar PWA Supervisor', 'tabler:activity-heartbeat', null],
                'manager' => ['Portal do Gestor', 'Monitoramento e aprovação de acessos de motoristas e supervisores.', 'Acessar Portal do Gestor', 'tabler:users', null],
            ],
        ],
    ];

    public function __construct(
        private readonly PublicContentStore $store,
        private readonly PublicChannelUrlResolver $urls,
    ) {
    }

    public function groups(): array
    {
        $groups = ['Cabeçalho' => [
            'eyebrow' => ['Identificação', 80, 'Canal público'],
            'title' => ['Título', 140, 'Hub de Módulos'],
            'description' => ['Descrição', 1000, 'Página de orientação pública com fluxos, portas de entrada e links de apoio para cada módulo do VEREDAS.'],
        ], 'Cartões laterais' => [
            'quickTitle' => BlogPublicContent::FIELDS['quickTitle'],
            'quickText' => ['Texto do primeiro cartão', 2000, 'Escolha um módulo ou canal para consultar suas opções de atendimento.'],
            'aboutTitle' => BlogPublicContent::FIELDS['aboutTitle'],
            'aboutText' => BlogPublicContent::FIELDS['aboutText'],
        ]];

        foreach (self::SECTIONS as $key => $section) {
            $groups[$section['heading']] = [
                $key.'Label' => ['Identificação da seção', 80, $section['label']],
                $key.'Heading' => ['Título da seção', 140, $section['heading']],
                $key.'Description' => ['Descrição da seção', 1000, $section['description']],
            ];
            foreach ($section['cards'] as $cardKey => [$title, $description, $action]) {
                $groups[$title] = [
                    $cardKey.'Title' => ['Título do cartão', 140, $title],
                    $cardKey.'Description' => ['Descrição do cartão', 1000, $description],
                    $cardKey.'Action' => ['Rótulo da ação', 100, $action],
                ];
            }
        }

        return $groups;
    }

    public function resolve(string $locale): array
    {
        $defaults = ['image' => '', 'imageAlt' => '', 'sectionOrder' => implode(',', array_keys(self::SECTIONS))];
        foreach ($this->groups() as $fields) {
            foreach ($fields as $key => $field) {
                $defaults[$key] = $field[2];
            }
        }
        foreach (self::SECTIONS as $key => $section) {
            $defaults[$key.'Order'] = implode(',', array_keys($section['cards']));
            foreach (array_keys($section['cards']) as $cardKey) {
                $defaults[$cardKey.'Visible'] = '1';
            }
        }

        return $this->store->resolve(self::PAGE, $locale, $defaults);
    }

    public function present(array $content): array
    {
        $sections = [];
        foreach (self::order($content['sectionOrder'], array_keys(self::SECTIONS)) as $key) {
            $definition = self::SECTIONS[$key];
            $cards = [];
            foreach (self::order($content[$key.'Order'], array_keys($definition['cards'])) as $cardKey) {
                if ('1' !== $content[$cardKey.'Visible']) {
                    continue;
                }
                [, , , $icon, $route] = $definition['cards'][$cardKey];
                $cards[] = [
                    'key' => $cardKey, 'icon' => $icon, 'route' => $route,
                    'url' => null === $route ? $this->urls->resolve($cardKey) : null,
                    'title' => $content[$cardKey.'Title'],
                    'description' => $content[$cardKey.'Description'],
                    'action' => $content[$cardKey.'Action'],
                ];
            }
            $sections[] = [
                'key' => $key, 'label' => $content[$key.'Label'], 'heading' => $content[$key.'Heading'],
                'description' => $content[$key.'Description'], 'cards' => $cards,
            ];
        }

        return $sections;
    }

    /** @param list<string> $keys
     *  @return list<string>
     */
    private static function order(string $order, array $keys): array
    {
        $items = array_intersect(explode(',', $order), $keys);

        return array_values(array_unique([...$items, ...$keys]));
    }
}
