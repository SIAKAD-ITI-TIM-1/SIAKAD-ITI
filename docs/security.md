# Security

What protects the system, what an attacker gets if a rule is broken, and what to do when you
find a hole. The rules are short because the application is small: session for pages, bearer
token for API clients, seven roles, one audit log.

## Authentication

| Path | Mechanism | Detail |
|---|---|---|
| Pages | Laravel session cookie | `HttpOnly`, `Secure`, `SameSite`; the token never touches `localStorage` |
| API | Bearer token from `POST /auth/login` | valid 43,200 seconds, revoked on `POST /auth/logout` |
| Data-changing calls | CSRF token | Blade `@csrf` on every form |

Passwords are hashed with bcrypt (cost 12). A wrong password and an unknown account return the
same `AUTHENTICATION_FAILED` response, so the endpoint cannot be used to enumerate accounts.

Sign-in is rate limited to six attempts a minute per client address and six a minute per
identifier (`RateLimiter::for('login')` in `AppServiceProvider`). One bucket alone would be wrong
for this campus: every student behind the same NAT would share six attempts, while a distributed
guess against one NIM would not be slowed at all. A change of password repeats a credential, so
it carries its own six-a-minute limit per client. Both answer `RATE_LIMITED` 429.

## Authorization

Seven roles: `STUDENT`, `LECTURER`, `ACADEMIC_ADVISOR`, `KAPRODI`, `ADMIN_ACADEMIC`, `BAAK`,
`MBKM_ADVISOR`.

- The role is read from the database on **every** request. A token proves identity, not
  permission — a role revoked in the database takes effect on the next request.
- Permission is checked on the server. A hidden button is a convenience, never a control.
- A student may read their own records and nobody else's; ownership is checked in the query, not
  in the view.
- Missing or invalid token → `401`. Valid user without the required role → `403`.

## Error types

Twelve types exist. A response never carries a stack trace, SQL fragment, or component version.

| Type | HTTP | When |
|---|---|---|
| `AUTHENTICATION_FAILED` | 401 | wrong credentials at sign-in |
| `UNAUTHORIZED_TOKEN` | 401 | token missing, expired, or revoked |
| `FORBIDDEN_ACCESS` | 403 | signed in but not allowed |
| `ACCOUNT_SUSPENDED` | 403 | account suspended for an unpaid overdue bill |
| `RESOURCE_NOT_FOUND` | 404 | requested record does not exist |
| `VALIDATION_ERROR` | 422 | payload does not satisfy the rules |
| `DUPLICATE_RESOURCE` | 409 | the same record already exists |
| `SCHEDULE_CONFLICT` | 409 | room, lecturer, or time clash |
| `STATE_CONFLICT` | 409 | action impossible for the current status |
| `RATE_LIMITED` | 429 | too many requests |
| `INTERNAL_SERVER_ERROR` | 500 | unexpected failure |
| `SERVICE_UNAVAILABLE` | 503 | a dependency is not ready |

## Data protection

- Input is validated at the boundary with form requests; query builder or Eloquent bindings only,
  no string-concatenated SQL.
- Uploaded photos are limited to 1 MB and re-checked server-side, not only in the form. The file
  is written to the private disk (`storage/app/private/photos/students/`), so it is not reachable
  as `/storage/...`; a second upload replaces the first and removes the replaced file.
- Every state change that matters — sign-in, failed sign-in, data change — is
  written to `audit_logs` with actor, time, and object. Passwords and tokens are never logged.
  `App\Services\AuditService` is the only writer, and it hashes the identifier on a failed
  sign-in: the table keeps a keyed digest and an empty actor, never the NIM or NIDN itself.
- Reads leave a row too (`<entity>.viewed`, one per signed-in read, written by
  `App\Http\Middleware\AuditRead`). The row keeps the query parameter names and never their
  values, because a search field can hold a student's name.
- Personal data is not copied into log lines, fixtures, or demo data. Demo data uses invented
  names.
- Production has `APP_DEBUG=false`; a stack trace on a public page leaks paths, queries, and
  versions at once.

## Secrets

- No secret in the repository, ever. `.env` is git-ignored, `.env.example` carries empty values.
- Keys live on the machine that needs them: developer laptop, or the server's `.env` with mode
  600.
- A secret that reaches a commit is rotated, not deleted in a follow-up commit — git history
  keeps the old value.
- Nothing in this repository belongs in a screenshot, a slide, or a chat message.

## Transport and deployment

- TLS terminates at the tunnel in front of the VPS; application ports bind to `127.0.0.1` only.
- The database is reachable from the Docker network, not from the internet.
- The Docker image runs the application, not a shell account. No `ssh` access for reviewers or
  agents; deployment is manual by the maintainer.

## Reporting a problem

Record it as a GitHub issue. For anything that would expose personal data — an injection, a
missing ownership check, a leaked credential — say so in the title, set the issue to a private
security advisory if the repository allows it, and tell the maintainer directly. Fix it in a
small pull request, add a test that fails before the fix, and note the change in
[`changelog.md`](changelog.md).
