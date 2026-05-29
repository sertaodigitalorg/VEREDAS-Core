# API

Servico backend principal do Core, agora baseado no projeto oficial `symfony/demo`.

## O que esta pronto

- autenticacao por formulario e usuarios demo;
- blog interno reutilizado como mural de avisos e atualizacoes;
- endpoints JSON do Core para metadados, avisos e sincronizacao Edge;
- fixtures para popular usuarios, posts e comentarios;
- bootstrap local para PostgreSQL no ambiente do Core.

## Endpoints relevantes

- `GET /health`
- `GET /api/v1/meta`
- `GET /api/v1/notices`
- `GET /api/v1/notices/{slug}`
- `POST /api/v1/sync`
- `GET /en/blog`
- `GET /en/login`

## Execucao local sem Docker

1. Instalar PHP 8.5+ e Composer.
2. Executar `composer install` dentro de `apps/api`.
3. Configurar `DATABASE_URL` em `.env.local` ou por variavel de ambiente.
4. Rodar `php bin/console doctrine:database:create --if-not-exists`.
5. Rodar `php bin/console doctrine:schema:update --force`.
6. Rodar `php bin/console doctrine:fixtures:load --no-interaction`.
7. Rodar `symfony server:start` ou `php -S 127.0.0.1:8000 -t public`.

## Credenciais demo

- `jane_admin / kitten`
- `tom_admin / kitten`
- `john_user / kitten`