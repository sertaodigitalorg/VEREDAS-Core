# VEREDAS Core

Estrutura inicial do Core de Mobilidade Publica Inteligente.

## Estrutura

- `apps/api`: backend principal em Symfony API.
- `apps/admin`: painel administrativo em Angular.
- `docs`: documentacao funcional e arquitetural do Core.
- `infra`: infraestrutura compartilhada do ambiente central.
- `integrations`: conectores e adaptadores para sistemas externos.
- `modules`: especializacoes de negocio por dominio municipal.

## Stack inicial

- Symfony Demo como base do backend em `apps/api`, com login, blog interno e fixtures.
- Angular standalone como base do admin em `apps/admin`.
- PostgreSQL, Redis, MQTT e PgAdmin via `docker-compose.yml`.

## Execucao em duas stacks Docker no WSL

- o Core roda na stack `veredas-core` em `c:/VEREDAS/VEREDAS-Core`;
- o Edge roda separadamente na stack `veredas-edge` em `c:/VEREDAS/VEREDAS-Edge`;
- a API do Core fica publicada em `localhost:8000` para consumo do admin e para sincronizacao recebida do Edge.
- o script unificado `c:/VEREDAS/scripts/wsl-stacks.ps1` ou `bash /mnt/c/VEREDAS/scripts/wsl-stacks.sh` opera as duas stacks no WSL.
- o `Makefile` da stack Core padroniza subida e parada individual de cada servico.

## Subida local

1. Copiar `.env.example` para `.env` se quiser customizar portas e credenciais.
2. Subir os servicos do Core com `docker compose up --build`.
3. Acessar a API em `http://localhost:8000/health`.
4. Acessar o admin em `http://localhost:4200`.
5. Acessar o blog/login interno do Symfony em `http://localhost:8000/pt_BR/blog` e `http://localhost:8000/pt_BR/login`.
6. Acessar o primeiro modulo funcional em `http://localhost:8000/pt_BR/modules/education`.

## Makefile da stack Core

Use dentro do WSL em `c:/VEREDAS/VEREDAS-Core`:

- `make up-all`
- `make down-all`
- `make status`
- `make logs`
- `make up-api`, `make down-api`
- `make up-admin`, `make down-admin`
- `make up-db`, `make down-db`
- `make up-redis`, `make down-redis`
- `make up-mqtt`, `make down-mqtt`
- `make up-pgadmin`, `make down-pgadmin`

### Alvos de aplicacao no container API

- `make api-shell`: abre `sh` dentro do container `api`.
- `make api-bash`: abre `bash` dentro do container `api`.
- `make api-composer`: reinstala dependencias PHP com Composer no container.
- `make api-console`: executa `php bin/console` no container para complementar com argumentos manuais.
- `make db-create`: cria o banco configurado se ainda nao existir.
- `make schema-update`: aplica o schema atual do Doctrine no PostgreSQL.
- `make fixtures-load`: recarrega os fixtures demo do Core.
- `make cache-clear`: limpa o cache Symfony.
- `make sync-events`: consulta os ultimos eventos persistidos em `sync_event`.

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

- documentacao geral do workspace: [VEREDAS principal](https://github.com/sertaodigitalorg/VEREDAS/blob/main/docs/README.md)
- indice geral: [docs/README.md](docs/README.md)
- arquitetura central: [docs/arquitetura/core-central.md](docs/arquitetura/core-central.md)
- integracoes institucionais: [docs/integracoes/README.md](docs/integracoes/README.md)
- especializacoes de negocio: [docs/modulos/README.md](docs/modulos/README.md)
- cenarios especificos do Core: [docs/modulos/cenarios-reais-teste.md](docs/modulos/cenarios-reais-teste.md)
- sincronizacao com o Edge: [docs/sincronizacao/edge-core.md](docs/sincronizacao/edge-core.md)