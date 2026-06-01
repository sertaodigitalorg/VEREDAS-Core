# Canais Externos do Core

## Objetivo

Definir a fronteira entre o VEREDAS-Core e os canais web/PWA publicados no repositorio `VEREDAS-PWA`.

## Origem oficial do frontend

O Core nao mantem mais codigo local do Portal do Aluno nem copias de PWAs operacionais.

- repositorio oficial: `https://github.com/sertaodigitalorg/VEREDAS-PWA.git`;
- app do aluno e familia: `portal-aluno`;
- apps operacionais: `pwa-motorista`, `pwa-monitor` e `pwa-paciente`.

## Papel do Core

O VEREDAS-Core permanece responsavel por:

- expor endpoints web e API consumidos pelos PWAs;
- oferecer fallback web para resolucao de contexto quando o Edge nao estiver acessivel;
- centralizar identidade, cadastro mestre e configuracao institucional;
- consolidar dados sincronizados e auditoria operacional.

## Portal do Aluno

O `portal-aluno` e o canal externo para aluno, pais e responsaveis. Ele deve cobrir principalmente:

- consulta de avisos e comunicados;
- acompanhamento de atendimento e transporte;
- jornadas de aluno, pais e responsaveis;
- futuras interacoes autenticadas com o Core.

## Governanca de repositorios

Mudancas de experiencia, layout, assets e fluxos do `portal-aluno` devem ser feitas em `VEREDAS-PWA`.
Mudancas de contrato, autenticao, dados e integracoes devem ser feitas no `VEREDAS-Core`.