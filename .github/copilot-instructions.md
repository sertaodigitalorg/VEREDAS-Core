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

Política oficial: https://github.com/sertaodigitalorg/VEREDAS/blob/chore/issue-83-governanca-dod-gate-local/docs/definition-of-done-gate-local.md. Em novas issues e entregas em desenvolvimento, proponha branch `<tipo>/issue-<numero>-<descricao>`; use no título do PR `#<numero> - [Componente] <título real da issue central>` e no corpo `Issues: sertaodigitalorg/VEREDAS#<numero>` e `Refs sertaodigitalorg/VEREDAS#<numero>`. Execute testes unitários e funcionais locais de software, cenários positivos/negativos e verificações adicionais conforme impacto. Evidencie SHA/ambiente/comandos/resultados; falha/skip/não execução não aprovam. Documentação pura exige validação documental e N/A justificado. Atualize documentação e conhecimentos aplicáveis, com PENDING_SYNC se a fonte MASTER não pôde ser verificada. Não substituir regras de promoção #45 nem exigir HTTPS pós-deploy no gate anterior à publicação.
