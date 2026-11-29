# SIAKAD ITI — Team 1

Academic information system for Institut Teknologi Indonesia, built by Team 1 as the
final project of the *Proyek Teknologi Informasi* course.

Laravel monolith (Blade + Tailwind) backed by PostgreSQL, shipped as a Docker image.

## Stack

| Layer | Tech | Version |
|---|---|---|
| Language | PHP | 8.5 |
| Framework | Laravel | 13 |
| Views | Blade + Tailwind CSS | 4 |
| Assets | Vite | 8 |
| Runtime JS | Node.js | 26 |
| Database | PostgreSQL | 18 |
| Tests | PHPUnit (via `php artisan test`) | 12 |
| Code style | Laravel Pint | 1 |
| Container | Docker + Docker Compose | 29 |

## Requirements (local development)

Docker is **not** used locally. Install these on your machine:

- PHP 8.5 with `pdo_pgsql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `intl`, `zip`, `bcmath`
- Composer 2.9+
- Node.js 26 and npm
- PostgreSQL 18

Verify:

```bash
php -v && composer -V && node -v && psql --version
php -m | grep -E 'pdo_pgsql|intl|zip|gd'
```

## Local setup

```bash
git clone https://github.com/SIAKAD-ITI-TIM-1/SIAKAD-ITI.git
cd SIAKAD-ITI

cp .env.example .env
php artisan key:generate

createdb siakad_<yourname>
php artisan migrate --seed

npm install
npm run dev        # terminal 1
php artisan serve  # terminal 2 -> http://localhost:8000
```

Each developer uses their own database (`siakad_<yourname>`) and their own test
database (`siakad_test_<yourname>`). Never point a local `.env` at staging or
production.

## Common commands

| Task | Command |
|---|---|
| Run tests | `php artisan test` |
| Check code style | `./vendor/bin/pint --test` |
| Fix code style | `./vendor/bin/pint` |
| Fresh database + demo data | `php artisan migrate:fresh --seed` |
| Build assets | `npm run build` |

## API mock

The frontend does not wait for the backend. `docs/openapi.yaml` is served as a mock:

```bash
npx --yes @stoplight/prism-cli@5 mock docs/openapi.yaml --port 4010
```

- Base URL `http://localhost:4010`; paths are used as written in the contract, without the
  `/api/v1` prefix (`/auth/login`, `/courses`, `/krs`).
- Endpoints that require a token answer `401` until one is sent. Any value is accepted:

  ```bash
  curl -H "Authorization: Bearer test" http://localhost:4010/courses
  ```

- Sign-in accepts any username and password and answers with the success envelope:

  ```bash
  curl -X POST -H 'Content-Type: application/json' \
    -d '{"username":"1152000050","password":"rahasia"}' \
    http://localhost:4010/auth/login
  ```

- Responses are generated from the schema, so values are placeholders (`"string"`, `0`). Good for
  layout, forms, empty and error states; not for checking a computed number. Test business
  arithmetic against the real application, not the mock.
- Nothing is installed for this: `npx` fetches the tool, the repository stays unchanged. Restart
  the mock after the contract changes.

## Project structure

```
app/                domain code (Controllers, Models, Requests, Resources)
database/           migrations, factories, seeders
docker/             nginx and supervisor config for the runtime image
resources/views/    Blade templates
routes/             web.php and api/ per module
tests/              Feature and Unit tests
```

## Environments

| Environment | URL | Branch | Database |
|---|---|---|---|
| Local | http://localhost:8000 | any | `siakad_<yourname>` |
| Staging | https://staging-siakad.ziza.asia | `staging` | `siakad_staging` |
| Production | https://siakad.ziza.asia | `main` | `siakad` |

Deployments are manual and performed by the backend maintainer.

## Contributing

Read [CONTRIBUTING.md](CONTRIBUTING.md) before opening a pull request.

## License

Academic project — internal use for the *Proyek Teknologi Informasi* course at
Institut Teknologi Indonesia.
