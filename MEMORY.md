# Memória de desenvolvimento

Leia [AGENTS.md](AGENTS.md) para as regras do repositório. Este guia é compartilhado.
Cada pessoa mantém suas notas de trabalho na pasta `.memory/` da raiz do checkout atual.
Cada worktree tem sua própria pasta. Uma clonagem nova pode começar sem ela.

## Rotina de trabalho

1. Antes de continuar uma tarefa, consulte a issue, o PR e a documentação aplicável.
   Leia apenas as notas locais relevantes. Confira a branch e o SHA antes de reutilizar resultados.
2. Crie pastas conforme a necessidade. Use `contexto/` para referências, `sessoes/` para
   anotações datadas, `atividades/` para planos por issue, `diagnosticos/` para investigações,
   `evidencias/` para capturas sanitizadas e `handoffs/` para a retomada do trabalho.
3. Ao encerrar, registre data, issue, branch, SHA, verificações executadas, pendências e
   próximo passo. Preserve notas existentes. Não guarde credenciais nem dados pessoais.
4. Registre decisões e evidências necessárias à equipe em documentação, issues ou PRs
   autorizados. Use links compartilháveis e resultados sanitizados. O trabalho de outra
   pessoa deve poder continuar sem acesso às suas notas locais.

## Antes de enviar alterações

- Confira `git status --short` e `git diff --cached --name-only`. O comando
  `git ls-files -- .memory` deve retornar vazio após a transição.
- Verifique a exclusão com `git check-ignore -v -- .memory/sessoes/exemplo.md`.
  A regra cobre qualquer extensão. Não use adição forçada nem copie notas para arquivos públicos.
- Mantenha este guia e `AGENTS.md` versionados. O Git não faz backup das notas ignoradas.

## Transição de checkouts antigos

Antes de atualizar uma branch que rastreava notas, trocar de branch ou remover uma
worktree, salve uma cópia privada de `.memory/` fora do checkout. A atualização pode
remover arquivos antes rastreados. Após atualizar, confirme a exclusão e restaure
as notas necessárias sem sobrescrever alterações locais. A retirada do índice
preserva o histórico dos commits anteriores.
