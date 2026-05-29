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
- PostgreSQL/PostGIS, Redis, MQTT e PgAdmin via `docker-compose.yml`.

## Subida local

1. Copiar `.env.example` para `.env` se quiser customizar portas e credenciais.
2. Subir os servicos do Core com `docker compose up --build`.
3. Acessar a API em `http://localhost:8000/health`.
4. Acessar o admin em `http://localhost:4200`.
5. Acessar o blog/login interno do Symfony em `http://localhost:8000/en/blog` e `http://localhost:8000/en/login`.

## Credenciais demo iniciais

- `jane_admin / kitten`
- `tom_admin / kitten`
- `john_user / kitten`

## Documentacao

- arquitetura central em `docs/arquitetura`;
- integracoes institucionais em `docs/integracoes`;
- especializacoes de negocio em `docs/modulos`.