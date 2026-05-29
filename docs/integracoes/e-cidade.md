# Integracao com e-Cidade

## Objetivo

Conectar o VEREDAS Core ao ERP publico municipal para consumir e publicar dados operacionais relevantes a frota, patrimonio, RH e cadastros institucionais.

## Escopos iniciais

- veiculos e patrimonio;
- motoristas e vinculos funcionais;
- manutencao e disponibilidade de frota;
- centros de custo e referencias administrativas.

## Estrategia tecnica

- adaptador dedicado em `integrations/e-cidade`;
- comunicacao preferencial por API REST quando disponivel;
- fallback para importacao agendada quando a API nao existir;
- trilha de auditoria para reconciliacao de cadastros.

## Regras de integridade

- o Core nao deve sobrescrever identificadores mestres do ERP sem mapeamento explicito;
- toda sincronizacao deve registrar carimbo temporal e origem;
- divergencias criticas devem entrar em fila de revisao operacional.
