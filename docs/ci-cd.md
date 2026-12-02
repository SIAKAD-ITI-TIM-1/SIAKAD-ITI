# Continuous integration

`.github/workflows/ci.yml` runs on every pull request against `main` or `staging`, and again on
the merge commit that lands on either branch. The second run matters: with pull requests alone the
newest commit on `staging` was never tested, and a green branch could only be inferred from the
pull request that produced it.

Workflow files carry step names, not explanations. The reasoning lives here so a reader has one
place to look.

## Gates

| Job | Step | What a failure means |
|---|---|---|
| `quality` | `composer audit --locked --no-dev` | a locked dependency has a published advisory |
| `quality` | `./vendor/bin/pint --test` | code style differs from the project style |
| `quality` | `npm ci && npm run build` | the assets cannot be built from the lockfile |
| `test` | `php artisan test` | behaviour differs from the tests, against PostgreSQL 18 |
| `image` | `docker build` | the image that staging and production run cannot be assembled |

## Jobs

Three jobs, one responsibility each, so a red run says what broke without opening a log.

- `quality` — no database and under a minute: dependencies, audit, style, assets.
- `test` — the PostgreSQL 18 service the contract asks for, running `php artisan test`.
- `image` — `needs: [quality, test]`, so an image is only assembled from a commit that already
  passed the other two. It is the only job holding `packages: write`; the rest keep
  `contents: read` and cannot touch the registry even if a step is compromised.

The three job names are the required status checks on both protected branches.

## Test environment

Nothing about the test database is written in this repository. The name, user, host and port come
from the repository variables `TEST_DB_NAME`, `TEST_DB_USER`, `TEST_DB_HOST` and `TEST_DB_PORT`,
and the password comes from the `TEST_DB_PASSWORD` secret. The job passes them to the service
container and to `php artisan test`; a `.env` generated from `.env.example` supplies the rest, so
no environment file with values sits in the tree. The only literal left is the `5432:5432` port
mapping, which is how GitHub publishes a service container rather than a project setting.

`phpunit.xml` still declares the driver and a default database name for a developer's machine. A
real environment variable wins over it, which is why CI can point the suite at the throwaway
container without editing the file, and why a local run stays on the test database instead of a
developer's working one.

## The image

The image is what staging and production actually run, and it used to be built for the first time
during a manual deploy. Three early pull requests fixed image problems that every other gate had
passed. Building it here moves that failure to the pull request, where it is cheap to see.

On a pull request the build is a check only. On a push to `main` or `staging` the same build is
tagged `prod-<sha>` or `staging-<sha>` and pushed to GHCR, because those lines run after every gate
in the same job has passed. Nothing is rebuilt later: the tag a deploy pulls is the image this run
produced.

The floating `staging` and `prod` tags are not written here. A floating tag means "the image that is
live", and only a deploy knows that; a build cannot.

Every image carries `APP_COMMIT` and `APP_BUILT_AT` as build arguments, which is what `GET /version`
reports back. That is how a running container answers "which commit are you".

## Cache

`actions/cache` stores the Composer cache at `~/.cache/composer`, the directory Composer 2 uses on
Linux. The earlier value, `~/.composer/cache`, never matched, so every run downloaded the PHP
packages again; the run log showed `Cache not found for input keys: composer-…` on each attempt.
Node packages are cached by `actions/setup-node` itself.

## Runtime versions

CI runs PHP 8.5 and Node 26, the same versions as the `Dockerfile` base images. When one moves,
the other moves in the same pull request.

## Deployment

`deploy-staging` is the last job of this workflow. It needs `image`, so the image exists before the
server is asked to pull it; it runs only for a push to `staging`, and its record lives in the
`staging` environment on GitHub. It joins the tailnet with an ephemeral node, installs a deploy key
whose `authorized_keys` entry accepts a tailnet source address only, and then runs one command
over ssh: `siakad-deploy <commit>`, the command the server provides. The script itself lives on the
VPS, not in this
repository: the repository holds the product, the server keeps the operations.

A push to `main` deploys nothing. It publishes `prod-<sha>` and stops there: production stays a manual
decision. The script, its checks and its rollback are described in [`deployment.md`](deployment.md).
