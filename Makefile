DC := docker compose
SERVICES := core-web db redis mqtt pgadmin ollama
CORE_WEB_EXEC := $(DC) exec core-web
OLLAMA_MODEL ?= llama3.2:3b

.PHONY: up down up-all down-all restart-all status logs \
	up-core-web down-core-web up-db down-db up-redis down-redis up-mqtt down-mqtt up-pgadmin down-pgadmin up-ollama down-ollama ollama-pull-model ollama-logs \
	core-web-shell core-web-bash core-web-composer core-web-console db-create migrations-status migrations-migrate migrations-validate schema-check schema-update fixtures-load cache-clear sync-events \
	up-api down-api api-shell api-bash api-composer api-console

up: up-all

down: down-all

up-all:
	$(DC) up -d --build

down-all:
	$(DC) down

restart-all:
	$(MAKE) down-all
	$(MAKE) up-all

status:
	$(DC) ps -a

logs:
	$(DC) logs --tail=120

up-core-web:
	$(DC) up -d --build core-web

down-core-web:
	$(DC) stop core-web

up-db:
	$(DC) up -d db

down-db:
	$(DC) stop db

up-redis:
	$(DC) up -d redis

down-redis:
	$(DC) stop redis

up-mqtt:
	$(DC) up -d mqtt

down-mqtt:
	$(DC) stop mqtt

up-pgadmin:
	$(DC) up -d pgadmin

down-pgadmin:
	$(DC) stop pgadmin

up-ollama:
	$(DC) up -d ollama

down-ollama:
	$(DC) stop ollama

ollama-pull-model:
	$(DC) exec ollama ollama pull $(OLLAMA_MODEL)

ollama-logs:
	$(DC) logs --tail=120 ollama

core-web-shell:
	$(CORE_WEB_EXEC) sh

core-web-bash:
	$(CORE_WEB_EXEC) bash

core-web-composer:
	$(CORE_WEB_EXEC) composer install --no-interaction

core-web-console:
	$(CORE_WEB_EXEC) php bin/console

db-create:
	$(CORE_WEB_EXEC) php bin/console doctrine:database:create --if-not-exists --no-interaction

migrations-status:
	$(CORE_WEB_EXEC) php bin/console doctrine:migrations:status

migrations-migrate:
	$(CORE_WEB_EXEC) php bin/console doctrine:migrations:migrate --no-interaction

migrations-validate:
	$(CORE_WEB_EXEC) php bin/console doctrine:migrations:up-to-date --fail-on-unregistered --no-interaction

schema-check:
	$(CORE_WEB_EXEC) php bin/console doctrine:schema:validate --skip-sync --no-interaction

schema-update:
	@echo "schema-update foi desativado: use migrations-status, migrations-migrate e schema-check." >&2
	@exit 2

fixtures-load:
	$(CORE_WEB_EXEC) php bin/console doctrine:fixtures:load --no-interaction

cache-clear:
	$(CORE_WEB_EXEC) php bin/console cache:clear --no-warmup

sync-events:
	$(CORE_WEB_EXEC) php bin/console doctrine:query:sql "SELECT event_id, status, occurred_at FROM sync_event ORDER BY occurred_at DESC LIMIT 20"

up-api: up-core-web

down-api: down-core-web

api-shell: core-web-shell

api-bash: core-web-bash

api-composer: core-web-composer

api-console: core-web-console