DC := docker compose
SERVICES := api admin db redis mqtt pgadmin
API_EXEC := $(DC) exec api

.PHONY: up down up-all down-all restart-all status logs \
	up-api down-api up-admin down-admin up-db down-db up-redis down-redis up-mqtt down-mqtt up-pgadmin down-pgadmin \
	api-shell api-bash api-composer api-console db-create schema-update fixtures-load cache-clear sync-events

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

up-api:
	$(DC) up -d --build api

down-api:
	$(DC) stop api

up-admin:
	$(DC) up -d --build admin

down-admin:
	$(DC) stop admin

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

api-shell:
	$(API_EXEC) sh

api-bash:
	$(API_EXEC) bash

api-composer:
	$(API_EXEC) composer install --no-interaction

api-console:
	$(API_EXEC) php bin/console

db-create:
	$(API_EXEC) php bin/console doctrine:database:create --if-not-exists --no-interaction

schema-update:
	$(API_EXEC) php bin/console doctrine:schema:update --force --no-interaction

fixtures-load:
	$(API_EXEC) php bin/console doctrine:fixtures:load --no-interaction

cache-clear:
	$(API_EXEC) php bin/console cache:clear --no-warmup

sync-events:
	$(API_EXEC) php bin/console doctrine:query:sql "SELECT event_id, status, occurred_at FROM sync_event ORDER BY occurred_at DESC LIMIT 20"