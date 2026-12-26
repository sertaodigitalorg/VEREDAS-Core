# Evidências documentais — VEREDAS#83

- Base validada: `e714a548` mais o worktree desta entrega.
- Ambiente: Windows, Git e Docker; validações Python 3.12 em container
  `python:3.12-alpine`.
- Escopo: somente governança, modelos e validador documental; nenhum workflow de
  produção ou código de runtime foi alterado.

## Comandos e resultados

| Comando | Resultado |
| --- | --- |
| `docker run --rm --mount type=bind,source=$PWD,target=/work -w /work python:3.12-alpine python scripts/validate_governance_docs.py --self-test` | PASS; documentação e casos positivos/negativos válidos |
| `docker run --rm --env TMPDIR=/work/.test-tmp --env PYTHONDONTWRITEBYTECODE=1 --mount type=bind,source=$PWD,target=/work -w /work python:3.12-alpine python -m unittest discover -s tests -p 'test_governanca*.py'` | PASS; 3 testes |
| `git diff --check` | PASS; sem erros de espaço ou conflito |

O validador cobre links estáveis, caminho canônico, presença dos requisitos de
DoD, ausência do link temporário da branch e qualificação positiva/negativa no
formato consumido pelo workflow de governança.

Testes unitários e funcionais do software: N/A justificado, pois a alteração é
exclusivamente documental e não altera runtime, dependências ou formato dos
workflows. CI, revisões e sincronização com Acervo/GPT_SOURCE/Source Pack seguem
pendentes; a sincronização é registrada como PENDING_SYNC até confirmação.
