# Integracao com i-Educar

## Objetivo

Receber dados academicos e cadastrais que sustentem o modulo de transporte escolar sem assumir a funcao de gestao escolar completa.

## Escopos iniciais

- alunos e matriculas;
- escolas e turnos;
- vinculo aluno-escola;
- frequencia e elegibilidade para transporte quando aplicavel.

## Estrategia tecnica

- sincronizacao periodica de dados mestres;
- consumo de APIs e webhooks quando disponiveis;
- georreferenciamento posterior no Core para planejamento de rotas;
- segregacao entre dado escolar de origem e dado operacional de mobilidade.

## Regras de integridade

- o i-Educar permanece como fonte oficial da vida escolar;
- o Core armazena apenas o necessario para a operacao do transporte;
- alteracoes operacionais nao devem corromper a origem academica.
