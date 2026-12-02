# Continuous integration

`.github/workflows/ci.yml` runs on every pull request against `main` or `staging`, and again on
the merge commit that lands on either branch. The second run matters: with pull requests alone the
newest commit on `staging` was never tested, and a green branch could only be inferred from the
pull request that produced it.

Workflow files carry step names, not explanations. The reasoning lives here so a reader has one
place to look.

## Gates

| Step | What a failure means |
|---|---|
| `composer audit --locked --no-dev` | a locked dependency has a published advisory |
| `./vendor/bin/pint --test` | code style differs from the project style |
| `php artisan test` | behaviour differs from the tests, against PostgreSQL 18 |
| `npm ci && npm run build` | the assets cannot be built from the lockfile |
| `docker build` | the image that staging and production run cannot be assembled |

A pull request cannot be merged while any gate is failing. `test` is the required status check on
both protected branches.

## Why the image is built on every run

The image is what staging and production actually run, and it used to be built for the first time
during a manual deploy. Three early pull requests fixed image problems that every other gate had
passed. Building it here moves that failure to the pull request, where it is cheap to see.

The build in this workflow is a check, not the artifact that gets deployed: the deployable image is
built and published from the same commit by a later stage of the pipeline.

## Cache

`actions/cache` stores the Composer cache at `~/.cache/composer`, the directory Composer 2 uses on
Linux. The earlier value, `~/.composer/cache`, never matched, so every run downloaded the PHP
packages again; the run log showed `Cache not found for input keys: composer-…` on each attempt.
Node packages are cached by `actions/setup-node` itself.

## Runtime versions

CI runs PHP 8.5 and Node 26, the same versions as the `Dockerfile` base images. When one moves,
the other moves in the same pull request.

## Not covered here

Deployment. Merging a pull request changes no server; the deployment procedure and its ordering
rules are in [`deployment.md`](deployment.md).
