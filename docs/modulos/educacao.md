# Modulo Educacao

## Finalidade

Especializar o Core para transporte escolar, da solicitacao do aluno ate a confirmacao de embarque e desembarque.

## Capacidades iniciais

- elegibilidade para transporte;
- georreferenciamento de alunos e pontos;
- planejamento de rotas escolares;
- listas esperadas de embarque;
- confirmacao de presenca por Edge e tratamento manual.

## Implementacao inicial no Core

- pagina funcional em `apps/core-web` na rota `/modules/education`;
- endpoint JSON em `/api/v1/modules/education/overview`;
- consumo de avisos internos do blog marcados com a tag `educacao`;
- exibicao dos eventos mais recentes persistidos em `sync_event`.

## Entidades de apoio

- aluno transportado;
- ponto escolar;
- rota escolar;
- janela de embarque;
- demanda reprimida.
