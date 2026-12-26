# Copilot — bootstrap

Read and apply [AGENTS.md](../AGENTS.md) before work. Follow its SDKA routing, local scope and review requirements.

## Fluxo comunitário

- Crie mudanças em uma branch de trabalho e abra o PR para `community`.
- Promova somente `community` para `integration` e `integration` para `main`.
- Não envie mudanças de trabalho diretamente para `integration` ou `main`.
- Trate `community`, `integration` e `main` como branches permanentes e protegidas.

## Rastreabilidade

As issues de trabalho e de publicação do VEREDAS-Core ficam centralizadas no repositório
[`sertaodigitalorg/VEREDAS`](https://github.com/sertaodigitalorg/VEREDAS/issues),
conforme a governança do workspace.

- PR para `community`: inclua uma linha `Issues: sertaodigitalorg/VEREDAS#12`.
  Mais de uma issue pode ser informada, separada por vírgula.
- PR para `integration` ou `main`: inclua uma linha
  `Publicação: sertaodigitalorg/VEREDAS#47`. A issue deve ter título iniciado por
  `Publicação:` e deve ser reutilizada nas duas promoções da candidata.
- Registre na descrição os testes realmente executados e as limitações conhecidas.

Consulte [Governança de contribuições](../docs/governanca-contribuicoes.md).

## DoD e gate local (#83)

Siga [VEREDAS#83](https://github.com/sertaodigitalorg/VEREDAS/issues/83), com
caminho canônico
`sertaodigitalorg/VEREDAS/docs/definition-of-done-gate-local.md`. Para novas
issues e entregas em desenvolvimento:

- proponha branch `<tipo>/issue-<numero>-<descricao>`;
- use título `#<numero> - [Componente] <título da issue central>` e, no corpo,
  `Issues: sertaodigitalorg/VEREDAS#<numero>` e
  `Refs: sertaodigitalorg/VEREDAS#<numero>`;
- execute localmente testes unitários e funcionais de software, casos positivos
  e negativos e verificações adicionais conforme impacto;
- registre SHA, ambiente, comandos, resultados e evidências sanitizadas;
  falha, skip ou não execução não é PASS;
- em documentação pura, justifique N/A dos testes de software e valide os
  documentos;
- atualize documentação e conhecimento, com links/versões ou N/A por classe e
  PENDING_SYNC quando a fonte MASTER não puder ser verificada;
- não substitua as regras da VEREDAS#45 nem antecipe a validação HTTPS
  pós-publicação ao gate local.

Documentação local executável: `python scripts\validate_governance_docs.py
--self-test`.
