# Fluxo Inicial de Sincronizacao Edge-Core

## Objetivo

Definir o contrato minimo de envio de eventos operacionais do Edge para o Core.

## Envelope inicial

Campos obrigatorios:

- `eventId`;
- `event`;
- `edgeId`;
- `occurredAt`;
- `payload`.

Campos opcionais recomendados:

- `aggregateType`;
- `aggregateId`;
- `traceId`;
- `context`.

## Fluxo inicial

1. O Edge gera um `eventId` unico por evento.
2. O payload e persistido localmente.
3. O Edge envia o envelope ao endpoint `POST /api/v1/sync`.
4. O Core valida o formato, aplica idempotencia por `eventId` e persiste o registro em `sync_event`.
5. O Core responde `202 Accepted` para novos eventos ou `200 duplicate` para reenvios do mesmo envelope.
6. O Edge marca o evento como aceito para reconciliacao posterior.

## Observacoes

- a primeira iteracao ja persiste o envelope recebido em `sync_event` para auditoria e observabilidade;
- novos eventos gravam `content_hash` canonico calculado com `occurredAt` em UTC, para reconhecer reenvios com offsets equivalentes independentemente do fuso do PHP e do PostgreSQL; a migration `Version20261229000000` deve ser aplicada antes do novo codigo;
- o log de eventos exibe `occurredAt` em UTC para eventos novos com `content_hash`, sem reinterpretar o instante conforme o fuso do servidor;
- eventos historicos permanecem com `content_hash IS NULL` e sem conversao automatica de `occurred_at`; para o fingerprint legado, o valor sem fuso e interpretado como UTC de forma consistente, mas divergencias de reenvio devem ser conciliadas explicitamente com as fontes originais;
- o rollback da migration aborta quando ja existem hashes persistidos, para nao destruir a identidade canonica dos eventos novos;
- o schema JSON compartilhado fica em `contracts/sync-event.schema.json`;
- o mesmo contrato deve ser reutilizado por simuladores, local API e consumidores do Core.