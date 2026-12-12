# ADR-0002 — Revisões de conteúdo institucional

**Status** Proposto para revisão no PR #22

**Data** 2026-12-12

## Contexto

A equipe municipal precisa publicar textos institucionais pelo Core, conferir uma prévia e voltar aos padrões quando necessário. A apresentação, as permissões e a auditoria devem continuar sob controle do aplicativo.

## Decisão

Manter os padrões versionados no código e o layout em Twig. Gravar publicações e restaurações como revisões no PostgreSQL, identificadas por página, idioma, autor e data. Resolver o conteúdo pela revisão mais recente. Representar a restauração como uma revisão com conteúdo nulo, que volta aos padrões vigentes. Usar texto simples com escape e uma permissão específica de edição institucional.

## Alternativas consideradas

- **Textos apenas no Twig ou nas traduções.** Mantêm o conteúdo versionado, mas cada alteração exigiria uma revisão de código e publicação.
- **Registro único sobrescrito a cada edição.** Simplifica a leitura, mas exige um mecanismo adicional para conservar autoria e histórico de restaurações.

## Consequências

- Publicação e restauração preservam a sequência de alterações e exigem apenas uma gravação de revisão cada.
- A restauração passa a refletir os padrões da versão do Core em execução. Atualizar esses padrões pode mudar páginas restauradas ou sem personalização vigente.
- Edições simultâneas produzem revisões distintas. O maior ID define o conteúdo vigente. O editor ainda não oferece comparação de versões nem bloqueio de edição concorrente.
- A tabela cresce com as edições. A interface limita a consulta às últimas dez revisões, e a retenção do histórico segue o banco da implantação.

[Guia técnico do mural](conteudo-institucional.md) · [Issue #82](https://github.com/sertaodigitalorg/VEREDAS/issues/82)
