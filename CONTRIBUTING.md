# Contribuições no VEREDAS-Core

Contribuições seguem o fluxo
`branch de trabalho -> community -> integration -> main`. Abra um PR para
`community` com a referência explícita à issue central do workspace. Não faça
merge, deploy ou migração destrutiva sem a aprovação correspondente.

Leia primeiro [AGENTS.md](AGENTS.md) e a
[Governança de contribuições](docs/governanca-contribuicoes.md). Para alterações
em `apps/core-web`, consulte também o [README da aplicação](apps/core-web/README.md).

## Definition of Done e gate local

A [VEREDAS#83](https://github.com/sertaodigitalorg/VEREDAS/issues/83), no
caminho canônico
`sertaodigitalorg/VEREDAS/docs/definition-of-done-gate-local.md`, define o gate
para novas issues e entregas em desenvolvimento. Registre:

- testes unitários e funcionais locais de software e verificações adicionais
  conforme impacto;
- casos positivos e negativos; falha, skip ou teste não executado não é PASS;
- SHA, ambiente, comandos, resultados e evidências sanitizadas;
- documentação técnica/funcional, manuais, ADRs, notas de versão e base de
  conhecimento, com links/versões ou N/A justificado por classe;
- PENDING_SYNC para fontes não confirmadas.

Entrega exclusivamente documental exige N/A justificado dos testes de software
e validação local:

```text
python scripts\validate_governance_docs.py --self-test
python -m unittest discover -s .github/tests -p test_governanca_promocoes.py -v
```

A suíte canônica acima é a mesma executada por CI. O comando anterior
`python -m unittest tests.test_governanca_promocoes` permanece como entrada
compatível, delegando à mesma suíte sem duplicar casos de teste.

O gate não substitui CI, revisão ou homologação. Mantenha o fluxo da VEREDAS#45
para issues de `Publicação:` e realize validação HTTPS somente após publicação.
