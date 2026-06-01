# Arquitetura do Core Central

## Visao geral

O VEREDAS Core concentra a camada operacional municipal da plataforma de mobilidade publica inteligente. Ele atua como nucleo neutro da operacao, responsavel por cadastro, planejamento, execucao, sincronizacao, auditoria e exposicao de eventos para os modulos especializados e para a Plataforma360.

## Papel do Core na arquitetura geral

O Core assume principalmente duas camadas da arquitetura:

- camada operacional municipal;
- ponto de integracao com a camada de inteligencia da Plataforma360.

Nesse contexto, o Core e responsavel por:

- gestao de passageiros;
- gestao de veiculos;
- gestao de motoristas e monitores;
- gestao de rotas, pontos e viagens;
- auditoria operacional;
- exposicao e consumo de eventos;
- sincronizacao com dispositivos Edge;
- integracao com sistemas publicos municipais.

## Componentes centrais

### Aplicacoes

- Symfony em `apps/core-web`, concentrando home inicial, backoffice em `/admin`, endpoints em `/api` e frontend Twig com Bootstrap em linguagem visual moderna inspirada em paineis como o Tabler;
- frontend web/PWA publicado no repositorio `VEREDAS-PWA`, com o app `portal-aluno` concentrando jornadas externas de aluno, pais e responsaveis.

### Dados e comunicacao

- PostgreSQL/PostGIS para persistencia transacional e geoespacial;
- Redis para cache, fila curta e apoio operacional;
- MQTT para eventos, telemetria e comunicacao distribuida.

### Integracoes previstas

- e-Cidade;
- i-Educar;
- Plataforma360.

## Dominios funcionais do Core

O Core deve manter entidades e servicos comuns, sem acoplar regras especificas de um unico dominio. Entre os agregados iniciais previstos estao:

- passageiros;
- veiculos;
- motoristas;
- monitores;
- rotas;
- viagens;
- eventos operacionais;
- ocorrencias;
- telemetria;
- sensores.

## Modularidade

As regras de negocio setoriais devem ser especializadas nos modulos em `modules`.

Modulos previstos inicialmente:

- educacao;
- saude;
- assistencia-social;
- administracao;
- obras;
- defesa-civil.

## Integracao com Edge

O Core nao executa a operacao embarcada localmente. Seu papel e:

- publicar configuracoes operacionais para os dispositivos embarcados;
- receber sincronizacoes offline posteriores;
- consolidar eventos e trilhas de auditoria;
- redistribuir atualizacoes para paines administrativos e integracoes.

## Relacao com os canais PWA

Os canais externos nao sao mantidos dentro do repositorio do Core. O papel do Core e:

- publicar APIs e fallback web para os apps do repositorio `VEREDAS-PWA`;
- centralizar autenticacao, cadastro mestre e regras institucionais compartilhadas;
- manter URLs e contratos estaveis para `portal-aluno`, `pwa-motorista`, `pwa-monitor` e `pwa-paciente`.

O detalhamento desses canais esta em `docs/arquitetura/canais-externos.md`.

## Integracao com Plataforma360

O Core Mobility nao concentra BI pesado. A responsabilidade da camada de inteligencia permanece na Plataforma360, enquanto o Core fornece:

- eventos operacionais;
- indicadores de base;
- trilhas auditaveis;
- dados consolidados para analytics e transparencia.

## Seguranca e governanca

Diretrizes iniciais para o Core:

- autenticacao baseada em JWT;
- controle de acesso por perfil e contexto;
- logs de auditoria;
- sincronizacao segura com Edge;
- protecao de dados sensiveis e biometricos;
- aderencia a LGPD e soberania municipal de dados.

## Roadmap inicial do Core

### Fase 1

- passageiros;
- veiculos;
- rotas;
- viagens;
- base offline-first.

### Fase 2

- sincronizacao com Edge;
- integracao com GPS e operacao embarcada;
- suporte aos PWAs operacionais.

### Fase 3

- integracoes com e-Cidade, i-Educar e Plataforma360;
- preparacao para IA embarcada e analytics avancado.