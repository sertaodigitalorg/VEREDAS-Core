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
- o schema JSON compartilhado fica em `contracts/sync-event.schema.json`;
- o mesmo contrato deve ser reutilizado por simuladores, local API e consumidores do Core.