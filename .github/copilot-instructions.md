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
