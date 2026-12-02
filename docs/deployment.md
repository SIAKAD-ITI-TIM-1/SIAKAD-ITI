# Deployment

Staging and production run the same Docker image on one VPS. Images are built by GitHub Actions and
published to the GitHub Container Registry (`ghcr.io/siakad-iti-tim-1/siakad-iti`); the VPS never
builds an image.

Staging is deployed automatically. A merge into `staging` (the default branch) that passes every
gate is published as `staging-<sha>` and then deployed by that same workflow run, and the site is
expected to change.

Production is not automatic. `main` produces a `prod-<sha>` image and nothing else; moving production
to it stays a manual decision by the backend maintainer. A merge is a code decision, a production
deploy is an operational one.

## What runs where

| Environment | Directory on the VPS | Host port | Image tag | Database |
|---|---|---|---|---|
| Production | `/srv/siakad` | `127.0.0.1:30000` | `prod-<sha>` (from `main`) | `siakad` |
| Staging | `/srv/siakad-staging` | `127.0.0.1:30001` | `staging-<sha>` (from `staging`) | `siakad_staging` |

Each directory holds `compose.yaml` and an `.env` (mode 600, never in git); there is no source
checkout on the server. The tag is selected by `IMAGE_TAG` in that `.env`
(`ghcr.io/siakad-iti-tim-1/siakad-iti:${IMAGE_TAG}`). The host ports are bound to localhost and
published to the internet by a tunnel; the containers are never exposed directly, and the database
is reachable only from the Docker network shared with PostgreSQL.

Each stack runs two services from one image:

- `app` — nginx plus php-fpm on port 8080, with the `/up` health check.
- `queue` — `php artisan queue:work --sleep=3 --tries=3 --max-time=3600`. The worker restarts
  hourly by design; that is a recycle, not a crash.

## Image lifecycle

`.github/workflows/ci.yml` builds the image on every run and, when that run is a push to `main` or
`staging`, pushes it to `ghcr.io/siakad-iti-tim-1/siakad-iti` as `prod-<sha>` or `staging-<sha>` once
the gates have passed. The `<sha>` tag is the artifact a deploy pulls and the one a rollback returns
to. Nothing publishes a floating tag: the deploy script on the VPS sets `IMAGE_TAG` to the
`staging-<sha>` it pulls, and a production release sets it to the `prod-<sha>` it releases. The
production stack still pins the older floating `prod`, so it cannot report the commit it runs;
switching it to a `prod-<sha>` is the remaining step under "Deploy production". The package is
public, so the VPS pulls without any registry login.

## Deploy staging

Nothing by hand. On a push to `staging`, `.github/workflows/ci.yml` opens a tunnel to the tailnet, signs
in as `vps` with a key that only recognises a tailnet source address, and runs
`siakad-deploy <commit>` over ssh, the command the server provides. The script lives on the VPS, not
in this
repository, and it pulls
`staging-<sha>`, brings the stack up, runs the migrations, caches configuration and routes, then
checks the result:

- `/up` answers 200;
- `/version` reports the commit that was just pushed;
- `/api/v1/krs` and `/api/v1/students` answer 401, which means the routes exist behind the token.

If any of that fails, the script puts `IMAGE_TAG` back to the previous `staging-<sha>`, brings that
image up, and exits non-zero. A failed deploy leaves the job red; nothing else merges until it is
green again. The deployment record lives in the `staging` environment on GitHub.

The script can be run by hand on the VPS for a rehearsal or a recovery:

```bash
siakad-deploy --check                  # no change: what is live, what is configured
siakad-deploy <40-character-commit>    # deploy that commit
```

The script is kept out of this repository on purpose: the repository is the product and is worked
on by the whole team, while the deploy script only ever runs on the server. The backend maintainer
owns it, keeps a copy off the VPS so a rebuilt server can be restored, and reads it on the server
when it changes instead of reviewing it in a pull request. What it does is still written down
above; if the two ever disagree, the contract above is what the deploy must satisfy.

## Deploy production

```bash
# on the VPS, in the environment's directory
docker compose pull
docker compose up -d
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan optimize
```

Before a production deploy, `main` must mirror `staging` (sync pull request), and `IMAGE_TAG` must be
set to the `prod-<sha>` being released, not the floating `prod`. Order matters: pull before `up`,
migrate before you trust the new code with traffic, then cache configuration and routes.
`migrate --force` is required because the shells are non-interactive.

Rules that come from running two environments with different data:

- Never `migrate:fresh` or `db:wipe` on staging or production.
- Never edit a merged migration; ship a corrective one.
- Run the new migration once, on staging, before touching production.
- If a deploy fails after `up -d`, roll back by setting `IMAGE_TAG` to the previous `<env>-<sha>`
  in `.env`, then `docker compose pull && docker compose up -d`. Rolling back the image does not
  undo a migration, which is why migrations must be backward compatible for one release.

## Verify after a deploy

```bash
docker compose ps                                  # both services running, app healthy
curl -fsS http://127.0.0.1:<port>/up               # health check returns 200
curl -fsS http://127.0.0.1:<port>/version          # commit and build time of what is running
docker compose exec app php artisan migrate:status # no pending migration
docker compose logs --tail=50 app                  # no stack trace
```

## Reading the request log

The application writes one JSON line per request to stderr, so the container log holds it:

```bash
docker compose logs --tail=200 app | grep '"message":"request"'          # last requests
docker compose logs --since=1h app | grep '"level_name":"ERROR"'         # 5xx answers only
```

A line looks like `{"message":"request","context":{"method":"GET","path":"/api/v1/audit-logs",
"status":200,"durationMs":12.4},"level":200,"level_name":"INFO",...}`. Monolog writes the level as
a number plus `level_name` as text, so filter on `level_name`. There is no query string, no
header, and no user id in the line — those three carry personal data or a token.

This is a log, not an alert, so a service on the server turns it into one. `siakad-monitor`
counts the 5xx answers of both containers and probes `/up` of both addresses every ten seconds,
then pushes four numbers into the statsd socket Netdata already listens on:

| Number sent | Chart Netdata keeps | Alarm |
|---|---|---|
| `siakad.prod_5xx` | `statsd_siakad.prod_5xx_counter` | `siakad_5xx_prod` — warning when the five-minute sum is above zero |
| `siakad.staging_5xx` | `statsd_siakad.staging_5xx_counter` | `siakad_5xx_staging` |
| `siakad.prod_up` | `statsd_siakad.prod_up_gauge` | `siakad_up_prod` — critical when `/up` is not 200 for two minutes |
| `siakad.staging_up` | `statsd_siakad.staging_up_gauge` | `siakad_up_staging` |

The script, its unit, and the alarm file live on the server, not in this repository:
`/usr/local/bin/siakad-monitor`, `/etc/systemd/system/siakad-monitor.service`, and
`/etc/netdata/health.d/siakad.conf`. Their master copies sit in the maintainer's
`~/.config/vps-contabo/siakad/`. To see the current state:

```bash
systemctl status siakad-monitor
curl -s 'http://127.0.0.1:19999/api/v1/alarms?all' | jq '.alarms | with_entries(select(.key | startswith("statsd_siakad")))'
```

The 5xx alarm was fired on purpose once, by writing one 5xx line into the production log: the
counter moved, and `siakad_5xx_prod` read WARNING with a value of 1 while the staging alarm stayed
CLEAR. The alarm carries `delay: down 5m`, so it stays raised a few minutes after the line leaves
the window — a short spike is not missed. The `/up` alarm shares the same wiring and sits at CLEAR,
because both addresses answer 200 today.

## Local development

Docker is not used locally. Run PHP and Vite directly as described in the README. The
`compose.yaml` in this repository is the deployment shape, not a development environment.

## What a developer does not do

Do not SSH into the VPS to deploy without being asked, do not change `.env` on a server, and do
not restart services to test a hunch. Report the problem in an issue; the maintainer deploys.