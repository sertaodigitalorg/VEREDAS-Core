# Portal do Aluno legado

Este diretório permanece apenas como apontamento de migração.

O Portal do Aluno ativo foi movido para o repositório `VEREDAS-PWA`:

- https://github.com/sertaodigitalorg/VEREDAS-PWA.git

Para executar ou evoluir o frontend, use a aplicação Angular `portal-aluno` no stack `VEREDAS-PWA`.
O `VEREDAS-Core` mantém apenas os endpoints web/API consumidos por esse PWA.# Portal Aluno

Historico local do antigo portal Angular de aluno, pais e responsaveis.

## Estado atual

Esta pasta nao e mais a origem oficial do frontend.

- a manutencao ativa foi movida para `https://github.com/sertaodigitalorg/VEREDAS-PWA.git`;
- o portal oficial agora roda como app `portal-aluno` dentro do repositorio `VEREDAS-PWA`;
- o Core deve apenas expor APIs e apontar para esse frontend externo.

## Estrutura inicial

- `src/main.ts`: bootstrap standalone da aplicacao.
- `src/app/app.component.*`: casca inicial do portal do aluno.
- `angular.json`: configuracao de build e serve.

## Objetivo inicial

Disponibilizar um portal externo para:

- consulta de avisos e comunicados;
- acompanhamento de atendimento e transporte;
- jornadas de aluno, pais e responsaveis;
- futuras interacoes autenticadas com o Core.

## Vinculo oficial

Para evolucao funcional, usar o repositorio `VEREDAS-PWA` e nao esta pasta legada.