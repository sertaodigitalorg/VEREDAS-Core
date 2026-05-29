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

## Subida local

1. Copiar `.env.example` para `.env` se quiser customizar portas e credenciais.
2. Subir os servicos do Core com `docker compose up --build`.
3. Acessar a API em `http://localhost:8000/health`.
4. Acessar o admin em `http://localhost:4200`.
5. Acessar o blog/login interno do Symfony em `http://localhost:8000/en/blog` e `http://localhost:8000/en/login`.
6. Acessar o primeiro modulo funcional em `http://localhost:8000/en/modules/education`.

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

- arquitetura central em `docs/arquitetura`;
- integracoes institucionais em `docs/integracoes`;
- especializacoes de negocio em `docs/modulos`.