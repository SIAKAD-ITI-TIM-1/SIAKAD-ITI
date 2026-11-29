# Configuration

Every setting comes from the environment. Nothing is hard-coded, and no real value is ever
committed. `.env.example` is the reference: it lists each variable with an empty value, and
`.env` is created from it per machine and never tracked by git.

## Setup

```bash
cp .env.example .env
php artisan key:generate
```

`APP_KEY` encrypts cookies and session data. A wrong or missing key makes every session invalid
and produces errors that look unrelated, so generate it first.

## Variables that matter

| Variable | Local | Staging / production | Notes |
|---|---|---|---|
| `APP_ENV` | `local` | `staging`, `production` | controls debug output and error verbosity |
| `APP_DEBUG` | `true` | `false` | must be false anywhere real users reach |
| `APP_URL` | `http://localhost:8000` | the public host | used when generating URLs |
| `APP_LOCALE` | `id` | `id` | interface language; `APP_FALLBACK_LOCALE=en` |
| `DB_CONNECTION` | `pgsql` | `pgsql` | PostgreSQL only, no SQLite anywhere |
| `DB_HOST` / `DB_PORT` | `127.0.0.1` / `5432` | container network name / `5432` | |
| `DB_DATABASE` | `siakad_<name>` | `siakad_staging`, `siakad` | one database per developer, never shared |
| `DB_USERNAME` / `DB_PASSWORD` | local role | set on the server only | never committed |
| `SESSION_DRIVER` | `database` | `database` | pages authenticate by session |
| `SESSION_LIFETIME` | `120` | `120` | minutes of idle time |
| `CACHE_STORE` | `database` | `database` | CI uses `array` |
| `QUEUE_CONNECTION` | `database` | `database` | the `queue` container runs `queue:work` |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stack` / `debug` | `stack` / `warning` | logs stay on the server |
| `MAIL_MAILER` | `log` | per deployment | mail is not part of the current scope |
| `FILESYSTEM_DISK` | `local` | `local` | profile photo uploads |

Deployment-only variables for `compose.yaml` (`COMPOSE_PROJECT_NAME`, `IMAGE_TAG`, `APP_PORT`,
`DB_NETWORK`) are described in [`deployment.md`](deployment.md).

## Test configuration

`phpunit.xml` sets its own database: `DB_CONNECTION=pgsql`, `DB_DATABASE=siakad_test`, and an
empty `DB_URL` so a stray value in `.env` cannot redirect the suite. Consequences:

- `php artisan test` needs a running PostgreSQL and a created `siakad_test` database.
- Use `siakad_test_<name>` on a shared machine to avoid two people fighting over one test schema.
- Tests never touch `.env` database settings, so the suite behaves the same on a laptop and in CI.

## Rules

- A new configuration value is added to `.env.example` in the same pull request that starts
  using it, with an empty value and a comment when the purpose is not obvious.
- Configuration is read through `config()`, never `env()`, outside `config/`.
- Personal values (`APP_URL` pointing at your machine, a debug port) never land in a commit.
