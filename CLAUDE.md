# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

SIAKAD ITI — academic information system for Institut Teknologi Indonesia. Laravel monolith (Blade + Tailwind) on PostgreSQL, deployed as a Docker image. Currently a scaffold: only the Laravel skeleton, `User` model, and default migrations exist. Domain modules are numbered M01–M16 (see `.github/ISSUE_TEMPLATE/task.yml`); commit scopes, migration names, and test files carry that prefix (`tests/Feature/M01AuthTest.php`).

`AGENTS.md` holds the hard rules for any agent; `README.md` holds setup. This file is the subset loaded automatically.

## Where the truth lives

Read the authoritative document before designing anything; do not restate it in code comments or new docs.

| Question | File |
|---|---|
| Request flow, layers, module map, auth model, response envelope | `docs/architecture.md` |
| Paths, payloads, status codes — authoritative contract, 72 paths / 92 operations | `docs/openapi.yaml` |
| 48 tables, naming rules, enums, migration rules | `docs/schema.md` |
| Env vars, test DB setup | `docs/configuration.md` |
| Roles, error-type vocabulary, secrets, reporting | `docs/security.md` |
| Staging/production layout, deploy steps, rollback | `docs/deployment.md` |
| Week-by-week module order | `docs/roadmap.md` |
| What changed, per version | `docs/changelog.md` |

`docs/openapi.yaml` is ~234 KB — grep for a path or operationId instead of reading it whole. The contract is authoritative for API work; a mismatch between code and contract is a bug in the code.

The ERD, SRS, and product backlog live outside the repository on purpose; if a doc here contradicts the ERD, the ERD wins and the doc gets fixed in the same PR.

## Domain rules that bite

- **Every column is prefixed with the full table name** (`bills.bills_status`, `krs_items.krs_items_class_id`). CR-2026-05, no exceptions. Primary keys are prefixed strings unless the table is a pure join table.
- Enums are stored as short codes enforced by a PostgreSQL `check` constraint or lookup table — never a bare `string` column. Adding a value means a migration.
- Business rules live in a service class. Controllers validate → call the service → return; Blade renders, never computes; a page and its API endpoint call the same service.
- API responses use one envelope (`success`, `code`, `message`, `data`, `meta` / `error.type`) and the twelve error types in `docs/security.md`. Never leak a stack trace, SQL fragment, or version.
- Roles (`STUDENT`, `LECTURER`, `ACADEMIC_ADVISOR`, `KAPRODI`, `ADMIN_ACADEMIC`, `BAAK`, `MBKM_ADVISOR`) are read from the database on every request — a token proves identity, not permission. Missing/invalid token → 401; wrong role → 403. Ownership is enforced in the query, not the view.
- RBAC, envelope, and audit logging are cross-cutting module **L**, not per-module work.

## Stack

PHP 8.5 · Laravel 13 · Blade + Tailwind CSS 4 · Vite 8 · Node 26 · PostgreSQL 18 · PHPUnit 12 (`php artisan test`) · Pint · Docker Compose.

## Commands

```bash
composer setup                        # install deps, .env, key, migrate, npm install + build
composer dev                          # serve + queue:listen + pail + vite in one terminal
php artisan serve                     # server only (dev DB must already exist)
npm run dev                           # Vite only (separate terminal)
createdb siakad_<yourname>            # once per machine
php artisan test                      # full suite, PostgreSQL only
composer test                         # config:clear + test; use if a cached config ignores phpunit.xml env
php artisan test --filter=ExampleTest # single test
php artisan test tests/Feature/X.php  # single file
./vendor/bin/pint --test              # style check (CI gate, no pint.json — Laravel preset)
./vendor/bin/pint                     # style fix
php artisan migrate:fresh --seed      # rebuild local/demo data
```

Local dev does **not** use Docker; `compose.yaml` is the deployment shape. Each developer uses their own database `siakad_<name>` and test DB `siakad_test_<name>`. Never point a local `.env` at staging or production.

## Before you call work finished

1. `./vendor/bin/pint --test`
2. `php artisan test`
3. `npm run build`

All three run in CI on PRs to `main`/`staging` and must pass. Also: tests added for changed behaviour, API changes recorded in `docs/openapi.yaml`, no secrets committed. PR checklist in `.github/pull_request_template.md`.

## Testing

- `phpunit.xml` pins `DB_CONNECTION=pgsql` and `DB_DATABASE=siakad_test`, `DB_URL=` (empty). Tests never touch `.env` DB settings, and never use SQLite — a running PostgreSQL with matching credentials is required locally.
- Two suites only: `tests/Unit` and `tests/Feature`. Name module tests by module prefix (`tests/Feature/M01AuthTest.php`).
- `tests/TestCase.php` is bare — DB-touching tests must opt into `RefreshDatabase` themselves (the scaffold's `ExampleTest` has it commented out).
- CI (`/.github/workflows/ci.yml`) runs against `postgres:18` with `.env` copied from `.env.example` and `key:generate`.

## Architecture notes

- Laravel 13 slim skeleton: no `app/Http/Kernel.php`, no `config/cors.php`; routing/middleware/exceptions configured in `bootstrap/app.php`. JSON error rendering is enabled for `api/*` and JSON requests there.
- Health endpoint `/up` is registered via `withRouting(health: '/up')` in `bootstrap/app.php`; the Docker image's `HEALTHCHECK` curls it.
- `withRouting()` currently wires only `web` + `commands`, and `laravel/sanctum` is **not installed** even though `docs/architecture.md` specifies bearer tokens via Sanctum. When M01 lands: add Sanctum, `api:` routing in `bootstrap/app.php`, and prefix paths with `api/` in feature tests.
- Models use PHP attributes (`#[Fillable([...])]`, `#[Hidden([...])]`) instead of `$fillable`/`$hidden` properties — follow that in new models.
- Locale is Indonesian (`APP_LOCALE=id`, faker `id_ID`). UI strings and seed data are in Indonesian; code, commits, and docs are English.
- `config/database.php` imports `Pdo\Mysql` (PHP 8.4+ `Pdo` namespace); don't downgrade PHP (composer allows `^8.3`, the Docker image and CI pin 8.5).

## Docker image

Multi-stage `Dockerfile`:
1. `node:26-alpine` builds assets into `public/build`.
2. `composer:2` installs production vendor (`--no-dev`, `--no-scripts`) then dumps an optimized autoloader.
3. `php:8.5-fpm` runtime copies both, installs nginx + supervisor + PHP extensions (`pdo_pgsql pgsql zip intl gd bcmath`), and runs both processes via `docker/supervisord.conf`.

Requests hit nginx on port **8080**, proxied to php-fpm on 9000; container exposes only 8080. `docker/php.ini` enables opcache with `validate_timestamps=0` (no hot code reload in the image). `compose.yaml` runs two services from the same image — `app` (HTTP) and `queue` (`queue:work`) — on an external `postgres_default` network; the queue service disables the inherited HTTP healthcheck, so keep HTTP healthchecks out of anything that is not the web server.

`.npmrc` sets `ignore-scripts=true`; the lockfile must stay in sync or `npm ci` fails in Docker and CI.

## Contribution rules (enforced in review)

- Branches: `main` ← `staging` ← `feat/*|fix/*|docs/*`; `hotfix/*` from `main`, PR to both `main` and `staging`. Branch pattern `<type>/<module>-<slug>` (e.g. `feat/M03-krs-items`), no owner in the name. Squash merge. Branch lives ≤ 3 days.
- PR size: 100–400 changed lines; above 600, split. One PR = one task. `AGENTS.md` is the full rule list.
- Conventional Commits, English imperative, module scope: `feat(M03): add KRS item endpoint`.
- One migration per PR; names carry the module prefix (`2026_12_01_0001_m03_create_krs_tables.php`); never edit a merged migration — add a corrective one; avoid drop/rename, expand first. Every new table gets its unique key or index in the same migration.
- `.env.example` is the single reference for required variables; empty values only. `config()` in application code, `env()` only inside `config/`.

## Do not

- Push to `main` or `staging`; deploy; SSH to the VPS; change server `.env`. Staging/production are deployed manually by the maintainer — commit and open a PR, stop there.
- Run `migrate:fresh` or `db:wipe` against anything but your own local database.
- Fix an out-of-scope problem silently inside a PR — open an issue instead.
