# API

Servico backend principal do Core, previsto para Symfony API.

## Estrutura inicial

- `public/index.php`: front controller HTTP inicial.
- `src/Application.php`: roteamento basico e resposta JSON.
- `src/Controller`: controladores iniciais de saude e metadados.
- `src/Support/bootstrap.php`: autoload local para desenvolvimento.

## Endpoints iniciais

- `GET /health`
- `GET /api/v1/meta`

## Execucao local sem Docker

1. Instalar PHP 8.2+.
2. Executar `composer run serve` dentro de `apps/api`.