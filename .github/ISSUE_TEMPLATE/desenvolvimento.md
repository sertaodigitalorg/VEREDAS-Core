---
name: Trabalho de desenvolvimento
about: Planejar uma contribuição ao VEREDAS-Core vinculada à issue central
title: "#<numero> - [Core] <título da issue central>"
labels: ""
assignees: ""
---

<!-- O backlog central permanece em https://github.com/sertaodigitalorg/VEREDAS/issues. -->

## Issue central e escopo

<!-- Use uma issue central existente quando houver; pesquise duplicidades. -->
Issues: sertaodigitalorg/VEREDAS#<numero>

## Critérios de aceite

<!-- Liste critérios verificáveis; não duplique uma entrega encerrada. -->

## DoD e gate local (VEREDAS#83)

Política estável: https://github.com/sertaodigitalorg/VEREDAS/issues/83

Caminho canônico: `sertaodigitalorg/VEREDAS/docs/definition-of-done-gate-local.md`

- [ ] Branch `<tipo>/issue-<numero>-<descricao>` originada de `community`; PR
      com `Issues: sertaodigitalorg/VEREDAS#<numero>` e referência `Refs:`.
- [ ] Testes unitários e funcionais locais PASS para software e verificações
      adicionais conforme impacto; documentação pura exige N/A e validação.
- [ ] Casos positivos e negativos cobertos; falha, skip ou não execução não é
      PASS.
- [ ] SHA, ambiente, comandos, resultados e evidências sanitizadas registrados.
- [ ] Documentação técnica/funcional, manuais, ADRs, notas de versão e base de
      conhecimento atualizados, com links/versões ou N/A por classe.
- [ ] Acervo, GPT_SOURCE e Source Pack sincronizados quando autorizado ou
      PENDING_SYNC registrado.
- [ ] CI, revisão e homologação tratadas separadamente; merge/deploy não
      autorizados pelo gate.
- [ ] Issue independente de `Publicação:` tratada após o gate, preservando a
      VEREDAS#45; HTTPS validado somente pós-publicação.
