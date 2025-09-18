LAMP Docker Starter
===================

Lightweight PHP + Apache + MySQL stack using Docker Compose, with a small Notes app to verify connectivity.

For step-by-step commands, see `INSTRUCTIONS.md`.

API Spec
--------
- OpenAPI file (project root): `openapi.yaml`
- Served in app: visit `/docs.php` (Swagger UI), which loads `/openapi.yaml`
- Live endpoints: `/api.php`, `/csrf.php`

Services
--------
- app: PHP 8.2 + Apache, serves files from `src/`
- mysql: MySQL 8.0 with init script to create a `notes` table
- phpmyadmin: Admin UI at http://localhost:8081 (optional but included)
- monitoring:
  - prometheus at http://localhost:9090
  - grafana at http://localhost:3000 (admin/admin)
  - exporters: mysqld-exporter, apache-exporter

Quick Start
-----------
1) Copy and adjust environment

   cp .env.example .env

   Update passwords or database names if desired.
   If port 8080 is busy, set a different host port, e.g. `APP_PORT=8082`.

2) Build and run

   docker compose up --build

   - App: http://localhost:8080
     (or http://localhost:$APP_PORT if changed)
   - phpMyAdmin: http://localhost:8081 (server: `mysql`)

3) Stop and clean up

   docker compose down

   To remove DB data, add `-v` to also remove the `db_data` volume:

   docker compose down -v

Notes App
---------
- Minimal CRUD example that writes to MySQL using PDO.
- Seed data comes from `mysql/init.sql` on first run.
- Source lives under `src/`. The main entry is `src/index.php`.

Project Layout
--------------
- docker-compose.yml             # Orchestrates app, mysql, phpmyadmin
- php/Dockerfile                 # PHP 8.2 + Apache with PDO MySQL
- php/php.ini                    # Dev-friendly PHP settings
- php/xdebug.ini                 # Xdebug 3 dev config (mounted)
  - Toggle with `PHP_ENABLE_XDEBUG` in `.env` (no rebuild)
- mysql/init.sql                 # Creates `notes` table, inserts sample rows
- src/db.php                     # PDO connection helper (reads env)
- src/index.php                  # Simple Notes UI
- .env.example                   # Template for environment variables
 - Makefile                      # Handy dev shortcuts
 - monitoring/                   # Prometheus + Grafana provisioning
   - prometheus.yml              # Scrape config (exporters)
   - grafana/provisioning/...    # Prometheus datasource

Common Tasks
------------
- View logs: docker compose logs -f
- Rebuild app only: docker compose build app
- Enter app shell: docker compose exec app bash
- Run MySQL client: docker compose exec mysql mysql -u$MYSQL_USER -p$MYSQL_PASSWORD $MYSQL_DATABASE
 - Makefile shortcuts available: `make up`, `make logs`, `make mysql`, etc.

Monitoring
----------
- Start everything: `docker compose up --build`
- Prometheus: http://localhost:9090 (targets: mysqld-exporter, apache-exporter)
- Grafana: http://localhost:3000 (login admin/admin)
  - Data source Prometheus is pre-provisioned.
  - Import dashboards from Grafana.com for “MySQL Exporter” and “Apache Exporter”.

Troubleshooting
---------------
- Port in use: If you see `Bind for 0.0.0.0:8080 failed: port is already allocated`, either stop the process using that port (`lsof -iTCP:8080 -sTCP:LISTEN`) or set `APP_PORT` in `.env` to a free port (e.g. 8082) and rerun `docker compose up`.
- MySQL timezone warnings: These are suppressed by `MYSQL_INITDB_SKIP_TZINFO=1`. If you need timezone tables populated instead, remove that env var and ensure tzdata is available inside the MySQL container.

Security Notes
--------------
- Do not use the example credentials in production.
- For production, configure persistent volumes, backups, stricter PHP settings, and HTTPS termination.

Debugging
---------
- Xdebug 3 is installed; enable by setting `PHP_ENABLE_XDEBUG=1` in `.env` and restarting the app (`docker compose restart app`). In VS Code, use the “Listen for Xdebug (Docker)” launch config, then set breakpoints under `src/`.

Code Style
----------
- PHPCS config at `phpcs.xml` (PSR-12). Run locally with `phpcs -p` or see `INSTRUCTIONS.md` for Docker-based command.
