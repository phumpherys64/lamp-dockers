DC = docker compose

.PHONY: up upb down downv ps logs logs-app logs-mysql build build-app exec-app exec-mysql mysql mysql-root seed restart-app restart all clean xdebug-on xdebug-off lint fix docs

up:
	$(DC) up -d

upb:
	$(DC) up --build -d

down:
	$(DC) down

downv:
	$(DC) down -v

ps:
	$(DC) ps

logs:
	$(DC) logs -f

logs-app:
	$(DC) logs -f app

logs-mysql:
	$(DC) logs -f mysql

build:
	$(DC) build

build-app:
	$(DC) build app

restart:
	$(DC) restart

restart-app:
	$(DC) restart app

exec-app:
	$(DC) exec app bash

exec-mysql:
	$(DC) exec mysql bash

mysql:
	$(DC) exec mysql mysql -u$$MYSQL_USER -p$$MYSQL_PASSWORD $$MYSQL_DATABASE

mysql-root:
	$(DC) exec mysql mysql -uroot -p$$MYSQL_ROOT_PASSWORD

clean: downv

# Toggle Xdebug without editing .env (overrides for this run)
xdebug-on:
	PHP_ENABLE_XDEBUG=1 $(DC) up -d

xdebug-off:
	PHP_ENABLE_XDEBUG=0 $(DC) up -d

# Lint and fix using PHPCS via Composer Docker image
lint:
	docker run --rm -v "$(PWD)":/app -w /app composer:2 sh -lc "composer global require squizlabs/php_codesniffer && /tmp/vendor/bin/phpcs -p"

fix:
	docker run --rm -v "$(PWD)":/app -w /app composer:2 sh -lc "composer global require squizlabs/php_codesniffer && /tmp/vendor/bin/phpcbf -p"

# Open API docs in browser (macOS/Linux)
docs:
	@set -a; [ -f .env ] && . ./.env; set +a; \
	URL="http://localhost:$${APP_PORT:-8080}/docs.php"; \
	if command -v open >/dev/null 2>&1; then open "$$URL"; \
	elif command -v xdg-open >/dev/null 2>&1; then xdg-open "$$URL"; \
	else echo "Open: $$URL"; fi

# Re-apply mysql/init.sql to current DB (may insert duplicate rows)
seed:
	$(DC) exec -T mysql sh -lc 'exec mysql -u"$$MYSQL_USER" -p"$$MYSQL_PASSWORD" "$$MYSQL_DATABASE"' < mysql/init.sql
