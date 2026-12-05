# Contributing

## Branch model

`staging` is the default branch: a fresh clone lands on it, a new pull request targets it, and it
is the first thing GitHub shows. `main` stays a normal branch with a narrower job: it holds what
has been released, and production is deployed from it.

| Branch       | Purpose                          | Direct push | Merged from                                                     |
| ------------ | -------------------------------- | ----------- | --------------------------------------------------------------- |
| `main`     | release / demo build             | no          | `staging`, `hotfix/*`                                       |
| `staging`  | integration and QA               | no          | `feat/*`, `fix/*`, `docs/*`                               |
| `feat/*`   | new feature                      | yes         | created from `staging`                                        |
| `fix/*`    | bug fix found on staging         | yes         | created from `staging`                                        |
| `docs/*`   | documentation, ERD, API contract | yes         | created from `staging`                                        |
| `hotfix/*` | urgent fix on a release          | yes         | created from `main`; PR to `main` **and** `staging` |
| `chore/*`  | tooling, CI, housekeeping        | yes         | created from `staging`; release syncs use `chore/L-main-sync*` cut from `main` |
| `test/*`   | test suite additions             | yes         | created from `staging`                                        |

The list is not exhaustive: new prefixes (`chore/*`, `refactor/*`, `test/*`) are
allowed as long as they are added to this table in the same pull request.

Branch name pattern: `<type>/<module>-<slug>`, for example `feat/M03-krs-items`.
The owner is not part of the branch name — the author is visible in the commit and the
pull request. Work on a branch for at most three days; the branch itself stays in the
repository after it is merged.

`main` is updated from `staging` only when a demo, a submission, or a release tag
(`R1`…`R5`) requires it.

Two steps are not what GitHub guesses, because the default branch is `staging`:

- A promotion pull request (`staging` → `main`) sets its base to `main` by hand. GitHub offers
  `staging`, and a `staging` → `staging` pull request cannot exist.
- A `hotfix/*` branch is cut from `main` in a terminal
  (`git switch -c hotfix/<module>-<slug> origin/main`); the button on GitHub would cut it from
  `staging` instead.

## Commits

Follow [Conventional Commits](https://www.conventionalcommits.org/):

```
feat(M03): add KRS item endpoint
fix(M07): reject payment when bill is settled
docs: update API contract reference
chore(ci): cache composer dependencies
```

Write the subject in English, imperative mood, no trailing period.

## Pull requests

- One pull request = one task.
- Target branch is `staging`. Only a promotion (`staging` → `main`) or a `hotfix/*` sets
  `main` as the base.
- Size: 100–400 changed lines. Above 600 lines, split the pull request.
- Fill in the pull request template: what changed, why, how it was tested, screenshots for UI.
- Request one reviewer: backend pairs review each other, frontend pairs review each other,
  and any UI change is reviewed by the UI/UX owner.
- Review is expected within three working hours.
- Merge with **squash**. Do not delete the branch on GitHub afterwards — a merged branch stays
  as a record of what was reviewed and when.

## Quality gates

Every pull request runs:

1. `./vendor/bin/pint --test`
2. `phpstan analyse` — Larastan at level 5; `phpstan-baseline.neon` records the errors that
   existed when the gate was switched on and may only shrink
3. `php artisan test` against PostgreSQL 18, then `migrate:fresh --seed` and a second seed, so the
   two commands a deploy runs are proven on an empty database and the seeder is proven idempotent
4. `npm ci && npm run build`, and `npm audit --audit-level=high`
5. `composer validate --strict` and `composer audit --locked` — every dependency, development ones
   included
6. The image staging and production run is built, then started and checked (`/up`, `/version`
   naming the commit, an anonymous API request answered with `401`) before it is published

A pull request cannot be merged while any gate is failing. Actions are pinned to full commit SHAs;
refreshing a pin or a dependency is a pull request opened by hand, when there is a reason for it.

The runtime versions the pipeline uses are repository secrets, not numbers written in the
workflow: `PHP_VERSION`, `NODE_VERSION`, `POSTGRES_IMAGE`, and `STAGING_URL` for the environment
link. Secrets rather than variables because the Actions extension cannot resolve a variable name and
marks every `vars.*` reference in the editor forever; and no literal fallback, because a fallback
would put the value back into the file. A missing secret therefore fails the job loudly, which is
the intended signal.

## Database changes

- At most one migration per pull request.
- Never edit a migration that has already been merged; add a corrective migration.
- Migration file names carry the module prefix: `2026_12_01_0001_m03_create_krs_tables.php`.
- Avoid destructive changes (drop/rename) in a single release; expand first, clean up later.
- `php artisan migrate --force` is executed only by the deployer.

## Secrets

- Never commit `.env`, tokens, passwords, or keys.
- `.env.example` contains empty values and is the single reference for required variables.
