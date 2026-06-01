# VEREDAS Core

Estrutura inicial do Core de Mobilidade Publica Inteligente.

## Estrutura

- `apps/core-web`: aplicacao Symfony que concentra home inicial, backoffice em `/admin` e endpoints em `/api`.
- `docs`: documentacao funcional e arquitetural do Core.
- `infra`: infraestrutura compartilhada do ambiente central.
- `integrations`: conectores e adaptadores para sistemas externos.
- `modules`: especializacoes de negocio por dominio municipal.

## Stack inicial

- Symfony Demo como base do `apps/core-web`, com login, blog interno, backoffice, fixtures e frontend Twig com Bootstrap em linguagem visual moderna inspirada em paineis como o Tabler.
- os PWAs web (portal aluno, motorista, monitor, paciente) estao no repositorio dedicado `VEREDAS-PWA`.
- PostgreSQL, Redis, MQTT, PgAdmin e Ollama (IA embarcada local) via `docker-compose.yml`.

## Execucao em duas stacks Docker no WSL

- o Core roda na stack `veredas-core` em `c:/VEREDAS/VEREDAS-Core`;
- o Edge roda separadamente na stack `veredas-edge` em `c:/VEREDAS/VEREDAS-Edge`;
- o VEREDAS-PWA roda em stack separada no repositorio `https://github.com/sertaodigitalorg/VEREDAS-PWA.git`;
- o `core-web` fica publicado em `localhost:8000` para home inicial, backoffice e sincronizacao recebida do Edge.
- o `portal-aluno` passa a ser publicado pela stack VEREDAS-PWA em `localhost:4401`.
- o script unificado `c:/VEREDAS/scripts/wsl-stacks.ps1` ou `bash /mnt/c/VEREDAS/scripts/wsl-stacks.sh` opera as duas stacks no WSL.
- o `Makefile` da stack Core padroniza subida e parada individual de cada servico.
- o servico `ollama` fica publicado em `localhost:11434` por padrao para inferencia local no backoffice.

## Subida local

1. Copiar `.env.example` para `.env` se quiser customizar portas e credenciais.
2. Subir os servicos do Core com `docker compose up --build`.
3. Acessar o `core-web` em `http://localhost:8000/health`.
4. Acessar o `portal-aluno` em `http://localhost:4401` pela stack VEREDAS-PWA.
5. Acessar o blog/login interno do Symfony em `http://localhost:8000/pt_BR/blog` e `http://localhost:8000/pt_BR/login`.
6. Acessar o backoffice interno em `http://localhost:8000/pt_BR/admin/post/`.
7. Acessar o primeiro modulo funcional em `http://localhost:8000/pt_BR/modules/education`.

## Makefile da stack Core

Use dentro do WSL em `c:/VEREDAS/VEREDAS-Core`:

- `make up-all`
- `make down-all`
- `make status`
- `make logs`
- `make up-core-web`, `make down-core-web`
- `make up-db`, `make down-db`
- `make up-redis`, `make down-redis`
- `make up-mqtt`, `make down-mqtt`
- `make up-pgadmin`, `make down-pgadmin`
- `make up-ollama`, `make down-ollama`
- `make ollama-pull-model` (usa `OLLAMA_MODEL`, padrao `llama3.2:3b`)
- `make ollama-logs`

### IA embarcada no admin (`/admin/ai`)

1. Subir o Core com `make up-all` (ou no minimo `make up-ollama make up-core-web`).
2. Baixar o modelo local com `make ollama-pull-model`.
3. Acessar `http://localhost:8000/admin/ai` para testar consultas administrativas via IA local.
4. Manter `AI_ALLOW_EXTERNAL=0` para operacao com dados sensiveis.

Variaveis de ambiente relevantes:

- `AI_PROVIDER` (padrao `ollama`)
- `OLLAMA_BASE_URL` (padrao interno `http://ollama:11434`)
- `OLLAMA_MODEL` (padrao `llama3.2:3b`)
- `AI_ALLOW_EXTERNAL` (padrao `0`)

### Aliases legados

- `make up-api`, `make down-api`

### Alvos de aplicacao no container core-web

- `make core-web-shell`: abre `sh` dentro do container `core-web`.
- `make core-web-bash`: abre `bash` dentro do container `core-web`.
- `make core-web-composer`: reinstala dependencias PHP com Composer no container.
- `make core-web-console`: executa `php bin/console` no container para complementar com argumentos manuais.
- `make db-create`: cria o banco configurado se ainda nao existir.
- `make schema-update`: aplica o schema atual do Doctrine no PostgreSQL.
- `make fixtures-load`: recarrega os fixtures demo do Core.
- `make cache-clear`: limpa o cache Symfony.
- `make sync-events`: consulta os ultimos eventos persistidos em `sync_event`.

Aliases legados disponiveis:

- `make api-shell`
- `make api-bash`
- `make api-composer`
- `make api-console`

## Script unificado no WSL

- `powershell -ExecutionPolicy Bypass -File c:/VEREDAS/scripts/wsl-stacks.ps1 up`
- `powershell -ExecutionPolicy Bypass -File c:/VEREDAS/scripts/wsl-stacks.ps1 status`
- `powershell -ExecutionPolicy Bypass -File c:/VEREDAS/scripts/wsl-stacks.ps1 logs`

## Credenciais demo iniciais

- `jane_admin / kitten`
- `tom_admin / kitten`
- `john_user / kitten`

## Tabelas principais

- `core_user` para usuarios autenticados;
- `blog_post`, `blog_comment`, `blog_tag` e `blog_post_tag` para o mural interno;
- `sync_event` para eventos persistidos vindos do Edge.

## Documentacao

- documentacao geral do workspace: [VEREDAS principal](https://github.com/sertaodigitalorg/VEREDAS/blob/main/README.md)
- indice geral: [docs/README.md](docs/README.md)
- arquitetura central: [docs/arquitetura/core-central.md](docs/arquitetura/core-central.md)
- canais externos PWA: [docs/arquitetura/canais-externos.md](docs/arquitetura/canais-externos.md)
- integracoes institucionais: [docs/integracoes/README.md](docs/integracoes/README.md)
- especializacoes de negocio: [docs/modulos/README.md](docs/modulos/README.md)
- cenarios especificos do Core: [docs/modulos/cenarios-reais-teste.md](docs/modulos/cenarios-reais-teste.md)
- sincronizacao com o Edge: [docs/sincronizacao/edge-core.md](docs/sincronizacao/edge-core.md)