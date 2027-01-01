# AGENTS.md — VEREDAS-Core

## Bootstrap SDKA

1. Leia README e instruções locais aplicáveis; consulte https://github.com/sertaodigitalorg/SD-Knowledge (AGENTS.md, skills/sertaodigital-core/SKILL.md, workflow de roteamento, knowledge.yaml, products.yaml, repositories.yaml e docs/SOURCE_OF_TRUTH.md).
2. Resolva a Skill veredas pelo índice. Enquanto inactive ou ausente, use contexto institucional e registre lacuna; não trate a Skill como autoridade ativa. Após ativação revisada, carregue skills/veredas/SKILL.md.
3. Drive é MASTER funcional; GitHub é MASTER técnico; GPT_SOURCE é derivado. Falha de acesso não prova inexistência. Aplique READ/WRITE/ACCESS.
4. Consulte https://github.com/sertaodigitalorg/VEREDAS/issues/2 e docs/TECHNICAL_DECISION_GOVERNANCE.md na SDKA antes de decisões técnicas.

## Escopo local

Antes de consultar ou atualizar a memória de desenvolvimento, leia [MEMORY.md](MEMORY.md). Mantenha o conteúdo de `.memory/` exclusivamente local.

Core: Symfony/Doctrine/PostgreSQL; leia README, Makefile, migrações, entidades, controllers e testes. Valide autorização no backend, concorrência, idempotência e proteção de evidências. Não presuma Angular admin nem substitua Twig sem gate.

## Fluxo de trabalho

- Baseline funcional: MVP municipal independente, Saúde e Educação, órgãos e instalações compartilhadas, frota, motoristas, escalas, identificação QR/NFC/RFID e sessões com evidências. Consulte o MASTER autorizado; não confunda requisitos com implementação.
- Inspecione código e testes atuais; trabalhe em branch e abra PR. Não faça merge, deploy ou migração destrutiva sem autorização. Use Makefile e comandos documentados; relate testes realmente executados e lacunas.
- Não exponha credenciais, fotos, GPS ou dados pessoais reais; use fixtures sintéticas. Identificadores físicos não são autenticação.
- Execute Cross-Layer Impact Check; sincronize fontes autorizadas ou registre Prompt Handoff/PENDING_SYNC. Preserve contratos e documente mudanças.

## DoD e gate local — VEREDAS#83

Siga a [política institucional aprovada em VEREDAS#83](https://github.com/sertaodigitalorg/VEREDAS/issues/83), cujo caminho canônico é
`sertaodigitalorg/VEREDAS/docs/definition-of-done-gate-local.md`. Aplique-a às novas
issues e entregas em desenvolvimento, sem reabrir automaticamente entregas
concluídas. Antes do encaminhamento para homologação:

- para software, valide localmente testes unitários e funcionais, regressão e os
  itens de integração, segurança, migração, build, offline e hardware conforme o
  impacto;
- registre o SHA exato, ambiente, comandos, resultados e evidências sanitizadas;
- cubra casos positivos e negativos; falha, skip ou teste não executado não é
  PASS;
- para documentação pura, justifique N/A dos testes de software e execute a
  validação documental;
- atualize documentação técnica/funcional, manuais, ADRs, notas de versão e base
  de conhecimento, com links e versões ou N/A por classe; registre PENDING_SYNC
  para Acervo, GPT_SOURCE ou Source Pack quando a fonte MASTER não for acessível.

Use branch `<tipo>/issue-<numero>-<descricao>` e PR para `community`; preserve
as regras de promoção da VEREDAS#45. CI, revisão, homologação, merge e deploy
continuam sendo aprovações distintas. A validação HTTPS é pós-publicação.
