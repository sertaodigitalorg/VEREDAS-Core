#!/usr/bin/env bash
set -euo pipefail

root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
app="$root/apps/core-web"
image=${CORE_MIGRATIONS_TEST_IMAGE:-veredas-core-ci:local}
database=
database_name=postgres
fixtures="$app/tests/Fixtures/Migrations"
expected_migrations=$(find "$app/migrations" -maxdepth 1 -type f -name 'Version*.php' | wc -l | tr -d '[:space:]')
if [[ ! $expected_migrations =~ ^[1-9][0-9]*$ ]]; then
    echo "Contagem inválida de migrações em $app/migrations: '$expected_migrations'." >&2
    exit 1
fi

if grep -R --line-number --fixed-strings 'doctrine:schema:update --force' \
    "$root/Makefile" "$app/Dockerfile"; then
    echo 'A inicialização não pode aplicar schema-update --force.' >&2
    exit 1
fi

cleanup() {
    local result=$?
    if [[ -n $database ]] && ! docker rm -f "$database" > /dev/null; then
        echo 'Falha ao remover o PostgreSQL temporário.' >&2
        result=1
    fi
    trap - EXIT
    exit "$result"
}
trap cleanup EXIT

database=$(docker run --pull never --rm -d --network none \
    --mount type=tmpfs,destination=/var/lib/postgresql/data,tmpfs-size=268435456 \
    -e POSTGRES_HOST_AUTH_METHOD=trust postgres:16)

ready=false
for ((attempt=0; attempt<60; attempt++)); do
    if docker logs "$database" 2>&1 | grep -q 'PostgreSQL init process complete; ready for start up.' &&
        docker exec "$database" pg_isready -U postgres -d postgres > /dev/null 2>&1; then
        ready=true
        break
    fi
    sleep 1
done
if [[ $ready != true ]]; then
    echo 'O PostgreSQL temporário não iniciou.' >&2
    exit 1
fi

console() {
    docker run --pull never --rm --network "container:$database" --entrypoint php \
        --mount "type=bind,source=$app,destination=/app" \
        --mount "type=bind,source=$fixtures,destination=/app/migrations,readonly" \
        -e APP_ENV=prod -e APP_DEBUG=0 -e APP_SECRET=teste-sintetico \
        -e "DATABASE_URL=postgresql://postgres@127.0.0.1:5432/$database_name?serverVersion=16" \
        "$image" bin/console "$@" --no-interaction --no-ansi
}

console_baseline() {
    local database_name=$1
    shift
    docker run --pull never --rm --network "container:$database" --entrypoint php \
        --mount "type=bind,source=$app,destination=/app" \
        -e APP_ENV=prod -e APP_DEBUG=0 -e APP_SECRET=teste-sintetico \
        -e "DATABASE_URL=postgresql://postgres@127.0.0.1:5432/$database_name?serverVersion=16" \
        "$image" bin/console "$@" --no-interaction --no-ansi
}

docker exec "$database" createdb -U postgres baseline_test
console_baseline baseline_test doctrine:migrations:migrate \
    'DoctrineMigrations\Version20261211115830'
docker exec "$database" psql -w -U postgres -d baseline_test -v ON_ERROR_STOP=1 \
    -c "INSERT INTO core_user (is_active, created_at, updated_at, full_name, username, email, password, roles) VALUES (true, now(), now(), 'Synthetic Upgrade User', 'upgrade-test', 'upgrade@example.invalid', 'synthetic', '[]');"
console_baseline baseline_test doctrine:migrations:migrate
console_baseline baseline_test doctrine:schema:validate
docker exec -i "$database" psql -w -U postgres -d baseline_test -v ON_ERROR_STOP=1 -v expected_migrations="$expected_migrations" <<'SQL'
SELECT set_config('veredas.expected_migrations', :'expected_migrations', false);
DO $$
DECLARE
    expected_count integer := current_setting('veredas.expected_migrations')::integer;
BEGIN
    IF (SELECT count(*) FROM doctrine_migration_versions) <> expected_count
       OR to_regclass('public.core_user') IS NULL
       OR to_regclass('public.core_institutional_configuration') IS NULL
       OR to_regclass('public.operations_vehicle') IS NULL
       OR to_regclass('public.operations_vehicle_history') IS NULL
       OR to_regclass('public.operations_operational_identifier') IS NULL
       OR to_regclass('public.operations_monitoring_board') IS NULL
       OR to_regclass('public.public_content_revision') IS NULL
       OR (SELECT count(*) FROM core_user WHERE username = 'upgrade-test') <> 1 THEN
        RAISE EXCEPTION 'O upgrade não preservou o baseline nem criou o esquema esperado';
    END IF;
END
$$;
INSERT INTO public_content_revision (page_key, locale, content, author, created_at)
VALUES ('home', 'pt_BR', '{"hero":"Sintético"}', 'migration-test', now());
SQL
console_baseline baseline_test doctrine:migrations:migrate

status=0
console_baseline baseline_test doctrine:migrations:execute --down \
    'DoctrineMigrations\Version20261214211653' > /dev/null 2>&1 || status=$?
if [[ $status == 0 ]]; then
    echo 'A migração com histórico não deve permitir down destrutivo.' >&2
    exit 1
fi
docker exec -i "$database" psql -w -U postgres -d baseline_test -v ON_ERROR_STOP=1 -v expected_migrations="$expected_migrations" <<'SQL'
SELECT set_config('veredas.expected_migrations', :'expected_migrations', false);
DO $$
DECLARE
    expected_count integer := current_setting('veredas.expected_migrations')::integer;
BEGIN
    IF (SELECT count(*) FROM doctrine_migration_versions) <> expected_count
       OR (SELECT count(*) FROM core_user WHERE username = 'upgrade-test') <> 1
       OR (SELECT count(*) FROM public_content_revision WHERE page_key = 'home') <> 1 THEN
        RAISE EXCEPTION 'Uma tentativa de down removeu dados do upgrade';
    END IF;
END
$$;
SQL

docker exec "$database" createdb -U postgres adoption_test
console_baseline adoption_test doctrine:schema:create
docker exec "$database" psql -w -U postgres -d adoption_test -v ON_ERROR_STOP=1 \
    -c "INSERT INTO core_user (is_active, created_at, updated_at, full_name, username, email, password, roles) VALUES (true, now(), now(), 'Synthetic Baseline User', 'baseline-test', 'baseline@example.invalid', 'synthetic', '[]');"
docker exec "$database" psql -w -U postgres -d adoption_test -v ON_ERROR_STOP=1 \
    -c "INSERT INTO public_content_revision (page_key, locale, content, author, created_at) VALUES ('home', 'pt_BR', '{\"hero\":\"Existente\"}', 'adoption-test', now());"
console_baseline adoption_test doctrine:schema:validate
console_baseline adoption_test doctrine:migrations:sync-metadata-storage
console_baseline adoption_test doctrine:migrations:version \
    'DoctrineMigrations\Version20261211115830' --add
console_baseline adoption_test doctrine:migrations:version \
    'DoctrineMigrations\Version20261214211653' --add
console_baseline adoption_test doctrine:migrations:migrate
console_baseline adoption_test doctrine:migrations:up-to-date --fail-on-unregistered
console_baseline adoption_test doctrine:schema:validate
docker exec -i "$database" psql -w -U postgres -d adoption_test -v ON_ERROR_STOP=1 -v expected_migrations="$expected_migrations" <<'SQL'
SELECT set_config('veredas.expected_migrations', :'expected_migrations', false);
DO $$
DECLARE
    expected_count integer := current_setting('veredas.expected_migrations')::integer;
BEGIN
    IF (SELECT count(*) FROM doctrine_migration_versions) <> expected_count
       OR to_regclass('public.operations_vehicle_history') IS NULL
       OR to_regclass('public.core_institutional_configuration') IS NULL
       OR (SELECT count(*) FROM core_user WHERE username = 'baseline-test') <> 1
       OR (SELECT count(*) FROM public_content_revision WHERE page_key = 'home') <> 1 THEN
        RAISE EXCEPTION 'A adoção do esquema existente alterou o registro ou os dados';
    END IF;
END
$$;
SQL

console doctrine:schema:create
console doctrine:schema:validate
console doctrine:migrations:sync-metadata-storage
console doctrine:schema:validate

status=0
console doctrine:migrations:up-to-date --fail-on-unregistered || status=$?
if [[ $status != 1 ]]; then
    echo "A migração sintética deveria estar pendente; código recebido: $status." >&2
    exit 1
fi
console doctrine:migrations:migrate
console doctrine:migrations:up-to-date --fail-on-unregistered
console doctrine:migrations:migrate

docker exec -i "$database" psql -w -U postgres -d postgres -v ON_ERROR_STOP=1 <<'SQL'
DO $$
BEGIN
    IF (SELECT count(*) FROM migration_test_probe) <> 1
       OR (SELECT count(*) FROM doctrine_migration_versions) <> 1 THEN
        RAISE EXCEPTION 'A migração não foi registrada exatamente uma vez';
    END IF;
END
$$;
INSERT INTO doctrine_migration_versions (version) VALUES ('DoctrineMigrations\Version20990101000001');
SQL

status=0
console doctrine:migrations:up-to-date --fail-on-unregistered || status=$?
if [[ $status != 2 ]]; then
    echo "Uma versão desconhecida deveria bloquear a verificação; código recebido: $status." >&2
    exit 1
fi

docker exec "$database" createdb -U postgres atomic_test
database_name=atomic_test
fixtures="$app/tests/Fixtures/AtomicMigrations"
if output=$(console doctrine:migrations:migrate 2>&1); then
    echo 'A migração sintética conflitante deveria falhar.' >&2
    exit 1
fi
if [[ $output != *'migration_atomic_missing_table'* ]]; then
    printf 'A migração falhou por motivo inesperado:\n%s\n' "$output" >&2
    exit 1
fi
docker exec -i "$database" psql -w -U postgres -d atomic_test -v ON_ERROR_STOP=1 <<'SQL'
DO $$
BEGIN
    IF to_regclass('public.migration_atomic_probe') IS NOT NULL
       OR (SELECT count(*) FROM doctrine_migration_versions) <> 0 THEN
        RAISE EXCEPTION 'A falha não reverteu a sequência de migrações';
    END IF;
END
$$;
SQL
echo 'Doctrine Migrations: aplicação única, versão desconhecida e reversão transacional verificadas.'
