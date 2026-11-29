# Deployment

Staging and production run the same Docker image on one VPS. Both are deployed **manually** by
the backend maintainer — merging a pull request changes nothing on the server. That is
intentional: a merge is a code decision, a deploy is an operational one.

## What runs where

| Environment | Directory on the VPS | Host port | Branch | Database |
|---|---|---|---|---|
| Production | `/srv/siakad` | `127.0.0.1:30000` | `main` | `siakad` |
| Staging | `/srv/siakad-staging` | `127.0.0.1:30001` | `staging` | `siakad_staging` |

Each directory holds `compose.yaml`, an `.env` (mode 600, never in git), and a copy of the
source the image is built from. The host ports are bound to localhost and published to the
internet by a tunnel; the containers are never exposed directly, and the database is reachable
only from the Docker network shared with PostgreSQL.

Each stack runs two services from one image:

- `app` — nginx plus php-fpm on port 8080, with the `/up` health check.
- `queue` — `php artisan queue:work --sleep=3 --tries=3 --max-time=3600`. The worker restarts
  hourly by design; that is a recycle, not a crash.

## Deploy a change

```bash
# on the VPS, in the environment's directory
git -C <source dir> fetch origin && git -C <source dir> checkout <branch> && git -C <source dir> pull --ff-only
docker compose build
docker compose up -d
docker compose exec app php artisan migrate --force
docker compose exec app php artisan optimize
```

Order matters: build before `up`, migrate before you trust the new code with traffic, then
cache configuration and routes. `migrate --force` is required because the shells are
non-interactive.

Rules that come from running two environments with different data:

- Never `migrate:fresh` or `db:wipe` on staging or production.
- Never edit a merged migration; ship a corrective one.
- Run the new migration once, on staging, before touching production.
- If a deploy fails after `up -d`, roll back by checking out the previous release tag, rebuilding,
  and bringing the stack up again. Rolling back the image does not undo a migration, which is
  why migrations must be backward compatible for one release.

## Verify after a deploy

```bash
docker compose ps                                  # both services running, app healthy
curl -fsS http://127.0.0.1:<port>/up               # health check returns 200
docker compose exec app php artisan migrate:status # no pending migration
docker compose logs --tail=50 app                  # no stack trace
```

## Local development

Docker is not used locally. Run PHP and Vite directly as described in the README. The
`compose.yaml` in this repository is the deployment shape, not a development environment.

## What a developer does not do

Do not SSH into the VPS to deploy without being asked, do not change `.env` on a server, and do
not restart services to test a hunch. Report the problem in an issue; the maintainer deploys.
