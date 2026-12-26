# Governança de contribuições do VEREDAS-Core

O VEREDAS-Core adota o fluxo comunitário do workspace VEREDAS:

```text
branch de trabalho -> community -> integration -> main
```

| Destino | Origem permitida | Finalidade |
| --- | --- | --- |
| `community` | branch de trabalho ou fork | Receber e revisar contribuições vinculadas a issues do VEREDAS |
| `integration` | `community` do próprio repositório | Formar e validar uma candidata integrada |
| `main` | `integration` do próprio repositório | Publicar a revisão técnica oficial do VEREDAS-Core |

As três branches são permanentes. Seus rulesets bloqueiam exclusão, force push e
alteração sem Pull Request. `community` e `integration` exigem ao menos uma
aprovação. A promoção para `integration` exige uma aprovação dos Guardiões
Digitais do VEREDAS; `main` exige duas.

## Branches de trabalho

Use nomes curtos e descritivos, com um prefixo compatível com a mudança, por
exemplo: `feat/sincronizacao-segura`, `fix/retry-outbox`, `docs/operacao-offline`
ou `chore/atualizar-dependencias`.

Branches de trabalho não são ambientes nem referências de publicação. Depois do
merge, podem ser removidas; `community`, `integration` e `main` não podem.

## Issues e PRs

O backlog permanece centralizado no
[`sertaodigitalorg/VEREDAS`](https://github.com/sertaodigitalorg/VEREDAS/issues).
Um PR para `community` deve conter uma linha como:

```text
Issues: sertaodigitalorg/VEREDAS#12, sertaodigitalorg/VEREDAS#34
```

Para promover uma candidata, crie no VEREDAS uma issue cujo título comece por
`Publicação:`. Use a mesma issue nos PRs `community -> integration` e
`integration -> main`:

```text
Publicação: sertaodigitalorg/VEREDAS#47
```

O PR deve informar os testes executados, seus resultados e as limitações. A
promoção não autoriza merge, deploy ou migração destrutiva fora das aprovações já
definidas no projeto.
Na promoção para `main`, o workflow confirma que a issue `Publicação:` é a mesma
do PR `community -> integration` cujo merge commit corresponde ao SHA promovido.

## Automação e configuração

O workflow `governanca-promocoes.yml` valida a origem das promoções, a autoria por
membro ativo dos Guardiões e as referências às issues centrais. Antes da primeira
promoção, um administrador deve configurar no repositório o segredo de Actions
`VEREDAS_TEAM_READ_TOKEN` com permissão mínima de leitura da associação ao time.

Como os checks são associados ao commit, o workflow valida em conjunto todos os
PRs abertos que compartilham o mesmo SHA. Uma execução de outro PR não pode
aprovar o contexto se qualquer PR aberto com esse SHA violar a política. O
fechamento de um PR também revalida os PRs restantes.

O workflow usa `pull_request_target`, mas nunca executa código da contribuição.
O checkout é fixado no `base.sha` da branch protegida e não persiste credenciais.
As execuções são serializadas por repositório e SHA.

Como o repositório é público, uma política de execução do GitHub Actions deve
autorizar `pull_request_target` exclusivamente para
`.github/workflows/governanca-promocoes.yml`. Sem essa política, o GitHub encerra
o workflow com `startup_failure` antes de criar os checks obrigatórios.

Os checks devem ser confirmados no GitHub Actions antes de serem exigidos nos
rulesets de cada branch. Durante a adoção, confira manualmente a origem da
promoção e as referências às issues nas branches em que o workflow ainda não
estiver presente.

## Impacto nos demais repositórios

Mudanças no VEREDAS-Core entram no workspace principal por um PR separado que
atualiza o commit fixado do submódulo. Para alterações de contratos, interfaces
ou comportamento funcional, execute o Cross-Layer Impact Check e sincronize
as fontes autorizadas aplicáveis.

## Definition of Done e gate local (#83)

A [política estável em VEREDAS#83](https://github.com/sertaodigitalorg/VEREDAS/issues/83),
no caminho canônico
`sertaodigitalorg/VEREDAS/docs/definition-of-done-gate-local.md`, vale para novas
issues e entregas ainda em desenvolvimento, sem reabrir automaticamente
entregas encerradas.

Antes de encaminhar um PR para homologação, exija:

- testes unitários e funcionais **locais** de software e verificações de
  regressão, integração, segurança, migração, build, offline e hardware
  conforme impacto;
- casos positivos e negativos; falha, skip ou teste não executado não é PASS;
- SHA exato, ambiente, comandos, resultados e evidências sanitizadas;
- documentação técnica/funcional, manuais, ADRs, notas de versão e base de
  conhecimento com links e versões ou N/A justificado por classe;
- PENDING_SYNC para Acervo, GPT_SOURCE ou Source Pack quando a fonte MASTER não
  puder ser verificada.

Uma entrega exclusivamente documental justifica o N/A dos testes de software,
mas executa `python scripts\validate_governance_docs.py --self-test` e valida
referências, exemplos e formatos. O PR de trabalho usa branch
`<tipo>/issue-<numero>-<descricao>` originada de `community`, título
`#<numero> - [Componente] <título>` e corpo com
`Issues: sertaodigitalorg/VEREDAS#<numero>` e
`Refs: sertaodigitalorg/VEREDAS#<numero>`.

O gate local não substitui revisão ou CI, não autoriza merge/deploy e não exige
validação HTTPS antes da publicação. A regra da VEREDAS#45 de reutilizar a
mesma issue `Publicação:` nas duas promoções permanece inalterada.
