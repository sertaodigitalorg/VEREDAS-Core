# ADR-0001: Presença online dos motoristas

- Status: Proposto; revisão e aprovação pendentes
- Data: 2026-12-04

## Contexto

Uma sessão autenticada pode continuar válida mesmo depois que o motorista fecha o aplicativo. Por isso, a existência de uma sessão não basta para indicar presença online no painel do supervisor.

## Decisão

- Registrar `lastSeenAt` em cada sessão de motorista. O Core inicializa o valor no login e o atualiza ao validar a sessão pelo endpoint `/api/v1/driver/auth/session`.
- Enquanto autenticado, o PWA Motorista consulta esse endpoint a cada 30 segundos. O temporizador é encerrado no logout ou ao destruir o componente.
- A API do supervisor retorna `isOnline` por motorista. O valor é `true` se houver uma sessão ativa e não expirada, pertencente a um motorista ativo, com atividade nos últimos 2 minutos.
- O PWA Supervisor atualiza a lista de motoristas a cada 30 segundos e exibe o estado online ou offline junto ao status cadastral.
- O logout invalida a sessão; sessões expiradas ou sem atividade recente são consideradas offline.
- Não usar WebSocket: o heartbeat HTTP atende à frequência necessária sem manter conexões persistentes.

## Consequências

- O estado pode levar até aproximadamente 2 minutos, mais o intervalo de atualização do painel, para refletir que o motorista ficou offline.
- O heartbeat gera uma consulta HTTP periódica por motorista conectado.
- `lastSeenAt` é nullable para manter compatibilidade com sessões existentes. Sessões antigas passam a sinalizar presença quando o PWA valida a sessão.
- O banco precisa ter a coluna `last_seen_at` em `operations_driver_session`; no ambiente local ela é aplicada pelo `doctrine:schema:update` já usado na inicialização do Core.
- A presença reflete atividade do app, não a localização ou disponibilidade operacional do motorista.

## Alinhamento e limites de escopo

- Este ADR registra presença da sessão de autenticação. Não define nem implementa a sessão operacional, escala, check-in/out ou concorrência descritos na issue [#24](https://github.com/sertaodigitalorg/VEREDAS/issues/24).
- O campo `isOnline` não implementa indicadores por órgão nem consolidação municipal da issue [#26](https://github.com/sertaodigitalorg/VEREDAS/issues/26).
- Esta funcionalidade não conclui o Technical Decision Gate da issue [#2](https://github.com/sertaodigitalorg/VEREDAS/issues/2), nem os critérios de governança e aprovação por PR da issue [#6](https://github.com/sertaodigitalorg/VEREDAS/issues/6).
- A mudança já estava implementada antes desta comparação; este ADR é retrospectivo e ainda requer revisão técnica.
- A documentação técnica do [SD-Knowledge: Technical Decision Governance](https://github.com/sertaodigitalorg/SD-Knowledge/blob/main/docs/TECHNICAL_DECISION_GOVERNANCE.md) e [Source of Truth](https://github.com/sertaodigitalorg/SD-Knowledge/blob/main/docs/SOURCE_OF_TRUTH.md) determina que documentação funcional tenha como MASTER o Drive.
- A comparação com `VEREDAS-MVP-1.0.md` na [pasta funcional do Drive](https://drive.google.com/drive/folders/1rVdKnstmRm47fQjo3sJTu4zdJj88tTSE) (baseline de 02/12/2026) confirmou que autenticação no aplicativo e sessão operacional são conceitos distintos. O baseline prevê check-in com seleção/confirmação do veículo, registro de foto, data, hora e geolocalização, validação de disponibilidade e prevenção transacional de sessões simultâneas; no check-out, a sessão operacional é encerrada e o veículo liberado. Também limita geolocalização a eventos operacionais, sem rastreamento contínuo.
- `lastSeenAt` representa somente atividade recente da sessão autenticada. Não registra localização, disponibilidade operacional, check-in ou check-out e, portanto, não substitui os fluxos pendentes da issue [#24](https://github.com/sertaodigitalorg/VEREDAS/issues/24). O escopo observado é compatível com a restrição de não fazer rastreamento contínuo.
- A MASTER funcional foi consultada para esta comparação; a sincronização/alteração da documentação funcional no Drive não foi feita nesta entrega.

## Validação

- Testes direcionados do Core cobrem a atualização do heartbeat e os estados online e offline.
- Os builds de produção dos PWAs Motorista e Supervisor foram executados com sucesso.
- A aprovação deste ADR, o PR de revisão e a sincronização documental com o Drive ainda não foram concluídos.
