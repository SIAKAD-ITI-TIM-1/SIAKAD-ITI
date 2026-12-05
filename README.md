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
| Run the API mock | see [`docs/api-mock.md`](docs/api-mock.md) |
| Deploy to staging or production | see [`docs/deployment.md`](docs/deployment.md) |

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

`staging` is the default branch and holds the newest merged code. `main` holds what has been
released, and it is what production runs.

| Environment | Branch | Database |
|---|---|---|
| Local | any | `siakad_<yourname>` |
| Staging | `staging` | `siakad_staging` |
| Production | `main` | `siakad` |

Staging deploys itself from the pipeline when a merge to `staging` passes every gate. Production is
manual and performed by the backend maintainer.

The hostnames are not written in this repository. They are operational facts about the team server
and belong to the deployment runbook; what a reader needs from this table is which branch reaches
which environment.

## Contributing

Read [CONTRIBUTING.md](CONTRIBUTING.md) before opening a pull request.

## License

Academic project — internal use for the *Proyek Teknologi Informasi* course at
Institut Teknologi Indonesia.
