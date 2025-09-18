INSTRUCTIONS
============

Step-by-step commands to run and manage this Dockerized LAMP stack.

Requirements
------------
- macOS/Linux with a running Docker engine.
- macOS: Start Docker Desktop (or use Colima/OrbStack/Rancher).

Runtime-specific Startup (macOS)
--------------------------------
- Docker Desktop:
  - Start the Docker app and wait for “Docker is running”.
  - Select context (if needed): `docker context use desktop-linux`
  - Verify: `docker info`

- Colima:
  - Start VM: `colima start`
    - Optional resources: `colima start --cpu 2 --memory 4 --disk 20`
  - Use context: `docker context use colima`
  - Verify: `docker info`

- OrbStack:
  - Start OrbStack app.
  - Use context: `docker context use orbstack`
  - Verify: `docker info`

- Rancher Desktop:
  - Start Rancher Desktop. In Settings → Container Runtime select “dockerd (moby)”.
  - Use context: `docker context use rancher-desktop`
  - Verify: `docker info`

Verify Docker Is Running
------------------------
- Show context: `docker context ls`
- Current context: `docker context show`
- Version/info: `docker version` and `docker info`
- macOS start (Docker Desktop): open the Docker app and wait until it says “Docker is running”.
- Colima alternative: `colima start` then `docker context use colima`

First Run
---------
1) Copy env file

   `cp .env.example .env`

   Optional: edit `.env` and set a free host port, e.g. `APP_PORT=8082`.

2) Build and start

   `docker compose up --build`

3) Open the app

   - App: `http://localhost:${APP_PORT:-8080}`
   - phpMyAdmin: `http://localhost:8081` (Server: `mysql`, User: `$MYSQL_USER`, Password: `$MYSQL_PASSWORD`)
   - API Docs (Swagger UI): `http://localhost:${APP_PORT:-8080}/docs.php`
   - Prometheus: `http://localhost:9090` (scrapes exporters)
   - Grafana: `http://localhost:3000` (login admin/admin)

Everyday Dev Commands
---------------------
- See running services: `docker compose ps`
- Tail logs (all): `docker compose logs -f`
- Tail logs (app): `docker compose logs -f app`
- Tail logs (mysql): `docker compose logs -f mysql`
- Rebuild app image: `docker compose build app`
- Restart only app: `docker compose restart app`
- Start/stop in background: `docker compose up -d` / `docker compose stop`
- Open a shell in app: `docker compose exec app bash`
- Quick health check: `curl -i http://localhost:${APP_PORT:-8080}`

Makefile Shortcuts
------------------
These wrap common docker compose commands:

- Start (detached): `make up`
- Start and rebuild: `make upb`
- Stop and remove: `make down`
- Stop and remove + volumes: `make downv` (erases DB)
- Logs (all/app/mysql): `make logs` / `make logs-app` / `make logs-mysql`
- Build images (all/app): `make build` / `make build-app`
- Exec shells: `make exec-app` / `make exec-mysql`
- MySQL shells: `make mysql` (app user) / `make mysql-root` (root)
- Toggle Xdebug: `make xdebug-on` / `make xdebug-off`
- Lint/Fix PHP: `make lint` / `make fix`
- Open API docs: `make docs`
- Re-seed database: `make seed` (re-runs `mysql/init.sql`; sample rows are idempotent)

Monitoring
----------
- Exporters:
  - MySQL: `mysqld-exporter` scrapes `mysql`
  - Apache: `apache-exporter` scrapes `http://app/server-status?auto`
- Prometheus:
  - Config: `monitoring/prometheus.yml`
  - UI: `http://localhost:9090` → Status → Targets
- Grafana:
  - UI: `http://localhost:3000` (admin/admin)
  - Datasource: Prometheus pre-configured
  - Import dashboards: left menu → Dashboards → Import → search for “MySQL Exporter” or “Apache Exporter”

Database Commands
-----------------
- MySQL shell (app user):

  `docker compose exec mysql mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"`

- MySQL shell (root):

  `docker compose exec mysql mysql -u root -p"$MYSQL_ROOT_PASSWORD"`

- Sample SQL once connected:

  `SHOW DATABASES; USE app_db; SHOW TABLES; SELECT * FROM notes LIMIT 5;`

Stop and Clean Up
-----------------
- Stop and remove containers (keep DB volume):

  `docker compose down`

- Stop and remove containers + DB volume (erases data):

  `docker compose down -v`

Port Troubleshooting
--------------------
- Error: `Bind for 0.0.0.0:8080 failed: port is already allocated`
- Find process on port (macOS/Linux):

  `lsof -iTCP:${APP_PORT:-8080} -sTCP:LISTEN -n -P`

- Stop that process (example):

  `kill <PID>` (or `kill -9 <PID>` if it won’t stop)

- Or change the host port: edit `.env` and set `APP_PORT=8082`, then rerun `docker compose up`

Docker Daemon Troubleshooting
-----------------------------
- Symptom: `Cannot connect to the Docker daemon...`
- macOS: Start Docker Desktop and wait for “Docker is running”.
- Check: `docker info` (should show server info without errors)
- Context switch (Desktop): `docker context use desktop-linux`
- Colima: `colima start && docker context use colima`

Notes
-----
- MySQL timezone warnings are suppressed via `MYSQL_INITDB_SKIP_TZINFO=1` (dev convenience).
- Seed data loads from `mysql/init.sql` on first run. Re-seeding is idempotent; use `make seed` to re-apply without duplicates. For a brand new DB, run `docker compose down -v` to remove volumes, then `docker compose up`.

API Usage (curl)
----------------
The JSON API lives at `/api.php`. For write operations (POST/PUT/DELETE) a CSRF token and session cookie are required.

0) Set a port variable (optional)

   `PORT=${APP_PORT:-8080}`

1) Get CSRF token (preferred)

   `CSRF=$(curl -s -c cookies.txt "http://localhost:$PORT/csrf.php" | jq -r '.csrf') && echo "$CSRF"`

   This also creates a PHP session and saves the cookie to `cookies.txt`.

   Alternative (from page HTML):

   - `curl -s -c cookies.txt "http://localhost:$PORT/" -o /tmp/index.html`
   - `CSRF=$(grep -o 'name="csrf" value="[^"]*"' /tmp/index.html | head -n1 | sed 's/.*value="//; s/".*//')`

2) List notes (no CSRF needed)

   `curl -s "http://localhost:$PORT/api.php?q=&page=1&per_page=10" | jq .`

3) Get a single note by id (no CSRF needed)

   `curl -s "http://localhost:$PORT/api.php?id=1" | jq .`

4) Create a note

   `curl -s -b cookies.txt -H "Content-Type: application/json" -H "X-CSRF-Token: $CSRF" -d '{"title":"Hello","body":"From curl"}' "http://localhost:$PORT/api.php" | jq .`

5) Update a note

   `curl -s -X PUT -b cookies.txt -H "Content-Type: application/json" -H "X-CSRF-Token: $CSRF" -d '{"title":"Updated","body":"New body"}' "http://localhost:$PORT/api.php?id=1" | jq .`

6) Delete a note

   `curl -i -X DELETE -b cookies.txt -H "X-CSRF-Token: $CSRF" "http://localhost:$PORT/api.php?id=1"`

Alternative (method override)
-----------------------------
If you can only POST form-encoded data, you can override the method:

- Update:

  `curl -s -X POST -b cookies.txt -H "X-CSRF-Token: $CSRF" -d '_method=PUT' -d 'title=Alt Update' -d 'body=Alt Body' "http://localhost:$PORT/api.php?id=1" | jq .`

- Delete:

  `curl -s -X POST -b cookies.txt -H "X-CSRF-Token: $CSRF" -d '_method=DELETE' "http://localhost:$PORT/api.php?id=1" -i`

Notes for curl usage
--------------------
- `cookies.txt` stores the session (PHPSESSID). Keep it in the project root or a temp location.
- `jq` is optional; install it for pretty JSON output (`brew install jq` on macOS).
- If your port differs, adjust `PORT` or use the raw number in the URLs.

API Docs
--------
- Swagger UI: `http://localhost:${APP_PORT:-8080}/docs.php`
- Spec file: `http://localhost:${APP_PORT:-8080}/openapi.yaml`

Xdebug (Step Debugging)
-----------------------
Configured for development with Xdebug 3 on port 9003.

1) Enable or disable Xdebug

   - Toggle in `.env`:
     - Enable: `PHP_ENABLE_XDEBUG=1`
     - Disable: `PHP_ENABLE_XDEBUG=0`
   - Apply change without rebuild: `docker compose restart app`

2) Build and run (first time):

   `docker compose up --build -d`

3) VS Code setup:

   - Open the workspace folder in VS Code.
   - Install recommended extension when prompted (PHP Debug).
   - Start debug configuration: “Listen for Xdebug (Docker)”.

4) Set breakpoints in files under `src/` and trigger a request:

   - Visit the app: `http://localhost:${APP_PORT:-8080}/`
   - Perform actions to hit PHP routes (e.g., add a note).

Notes:
- Config file: `php/xdebug.ini` (mounted into container). Defaults to `start_with_request=yes`.
- Host mapping: uses `xdebug.client_host=host.docker.internal` (works on Docker Desktop macOS/Windows). On Linux, set your host IP instead in `php/xdebug.ini`.
- Port: 9003; ensure it’s open and not in use by other debuggers.

Code Style (PHPCS)
------------------
- Config: `phpcs.xml` (PSR-12 base). Targets `src/`.
- Run locally (Homebrew): `brew install php-code-sniffer && phpcs -v`
- Run checks: `phpcs -p`
- Fix auto-fixable issues: `phpcbf -p`
- Or via Docker (Composer image):

  `docker run --rm -v "$PWD":/app -w /app composer:2 sh -lc "composer global require squizlabs/php_codesniffer && /tmp/vendor/bin/phpcs -p"`
