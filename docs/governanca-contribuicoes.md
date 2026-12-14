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

O workflow usa `pull_request_target` somente para metadados: não faz checkout nem
executa código da contribuição.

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

A [política central no Workspace](https://github.com/sertaodigitalorg/VEREDAS/blob/chore/issue-83-governanca-dod-gate-local/docs/definition-of-done-gate-local.md) vale para novas issues e entregas ainda em desenvolvimento, sem reabrir automaticamente entregas encerradas. Antes de considerar um PR pronto para homologação, exigir gate local com testes **unitários e funcionais** de software, testes complementares por impacto, cenários positivos/negativos, SHA/ambiente/comandos/resultados e evidências sanitizadas. Falha, skip e não execução não configuram PASS. Documentação pura deve validar referências e justificar N/A de testes de software. Atualizar manuais/documentação/ADRs/notas/conhecimento com links e versões, indicando PENDING_SYNC para fontes inacessíveis. PR de trabalho usa branch `<tipo>/issue-<numero>-<descricao>` originada de community; título identifica número e nome da issue central, corpo traz `Issues: sertaodigitalorg/VEREDAS#<numero>` e `Refs sertaodigitalorg/VEREDAS#<numero>`. Gate pré-publicação não substitui revisões/CI, não exige deploy prévio e não altera a regra #45 de reutilização da issue `Publicação:` nas promoções.
