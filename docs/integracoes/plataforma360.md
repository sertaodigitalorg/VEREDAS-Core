# Integracao com Plataforma360

## Objetivo

Entregar eventos, indicadores e dados consolidados para analytics, BI, transparencia e inteligencia estrategica municipal.

## Escopos iniciais

- eventos operacionais normalizados;
- indicadores de ocupacao, viagem e pontualidade;
- trilhas auditaveis;
- metadados sobre sincronizacao e uso do Edge.

## Estrategia tecnica

- publicacao orientada a eventos;
- contratos versionados para payloads compartilhados;
- desacoplamento entre operacao transacional e consumo analitico;
- retentativa segura em falhas de entrega.

## Regras de integridade

- o Core publica fatos e nao calculos analiticos pesados;
- dados sensiveis devem ser anonimizados ou minimizados quando necessario;
- toda exportacao deve respeitar governanca, LGPD e soberania municipal.
