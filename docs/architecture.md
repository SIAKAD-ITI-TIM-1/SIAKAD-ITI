# Architecture

One Laravel application, server-rendered pages, one PostgreSQL database, one Docker image.
This document describes the shape the code must keep as modules land.

## Request flow

```
Browser ──► nginx :8080 ──► php-fpm ──► routes/web.php  ──► Web Controller ──┐
API client ─► /api/v1/*  ──► routes/api/  ──► Api Controller ───────────────┤
                                                                             ▼
                                                                          Service
                                                                             │
                                                                    Models / Query builder
                                                                             │
                                                                       PostgreSQL 18
```

- Pages use a session cookie. API clients use a bearer token. Both paths call the same service,
  so a number shown on a page and the same number returned by the API can never diverge.
- Controllers stay thin: validate the request, call the service, return a response. Any rule
  with a condition in it — credit limits, prerequisite checks, grade publishing — belongs in a
  service class.
- The audit trail is written by `App\Services\AuditService`. A controller calls it at the point the
  event happens; no module writes to `audit_logs` on its own, so the action names stay in one
  place.
- Every request leaves one JSON line through `App\Http\Middleware\LogRequest` and
  `App\Services\RequestLogService`: method, path, status, duration. The query string, the headers,
  and the user id stay out of it on purpose. A 5xx answer is written at error level, so
  `grep '"level_name":"ERROR"'` on the container log is the short list of failures.
- Blade templates render, they do not compute. No business arithmetic in a view.

## Modules

The system is split into 16 modules plus cross-cutting work. Module codes are used in commit
scopes, migration names, issue labels, and test file names (`tests/Feature/M01AuthTest.php`).

| Code | Module | Scope |
|---|---|---|
| M01 | Authentication and users | sign-in, sign-out, identity, password, photo, language, suspension |
| M02 | Master data | units, study programs, curricula, courses, classes, academic periods, students, lecturers |
| M03 | Academic | KRS, KRS items, advisor approval, KRS windows, schedules, leave |
| M04 | Grades and study results | grade components, final grades, KHS, transcript, progress, repeats |
| M05 | Questionnaire | course and lecturer questionnaire as a gate before grades are visible |
| M06 | Attendance | class sessions and attendance recap |
| M07 | Finance | bills, payment channels, invoices, payment history |
| M08 | Letters | letter types, requests, two-level approval |
| M09 | Activities and achievement | activities, evidence, SKPI material |
| M10 | Supporting activities | KKN, work practice, student creativity program, competitions |
| M11 | Consultation | topics, advisor replies, status |
| M12 | Final project | proposal, stage, supervisor, examiner, yudisium |
| M13 | MBKM | MBKM activities and credit conversion |
| M14 | Information | announcements, notifications, calendar, forum, help, release notes |
| M15 | Integrated services | per-role menu, device tokens, outbound links |
| M16 | Printable documents | biodata, active letter, KRS, schedule, transcript, KHS, activities |
| L | Cross-cutting | RBAC, API contract and envelope, three environments, quality gate, audit log |

Dependencies run in that order: M01 and M02 unblock everything, M03 depends on both, M04 depends
on M03, and M07–M13 depend on M01–M04. Details and the week-by-week plan are in
[`roadmap.md`](roadmap.md).

## Authentication and authorization

| Caller | Mechanism | Rule |
|---|---|---|
| Pages | Laravel session, `HttpOnly` + `Secure` + `SameSite` cookie | token never stored in `localStorage` |
| API clients | bearer token from `POST /auth/login`, valid 43,200 seconds, revoked on logout | issued by Laravel Sanctum |
| Data-changing requests | CSRF token | Blade `@csrf` on every form |

Seven roles exist: `STUDENT`, `LECTURER`, `ACADEMIC_ADVISOR`, `KAPRODI`, `ADMIN_ACADEMIC`,
`BAAK`, `MBKM_ADVISOR`. The role is read from the database on every request, not trusted from
the token, so a role change takes effect immediately. A request without a valid token gets
`401`; a valid user without the right role gets `403`.

## API shape

Every API path lives under `/api/v1`. Responses use one envelope:

```json
{ "success": true,  "code": 200, "message": "...", "data": { }, "meta": null }
{ "success": false, "code": 422, "message": "...", "error": { "type": "VALIDATION_ERROR", "details": [] } }
```

Errors carry a type, never a stack trace, SQL fragment, or component version. The twelve types
and their HTTP codes are listed in [`security.md`](security.md#error-types). Paths,
payloads, and per-endpoint status codes are in [`openapi.yaml`](openapi.yaml) —
73 paths, 93 operations, contract version 1.6.

### Uploads

`PUT /students/{studentId}/photo` is the only endpoint that takes a file. PHP fills `$_FILES`
for POST bodies only, so a real client sends it as `POST` with `_method=PUT` in the body; the
route stays a `PUT` in `routes/api/m01.php` and in the contract, and Laravel's method override
reaches it. The bytes land on the private disk (`storage/app/private/photos/students/`), never
under `public/`, and the answer carries the stored path in `photoPath` — the contract exposes no
URL that serves that file back (issue #154).

## Environments

| Environment | Where | Database | Deploy |
|---|---|---|---|
| Local | each developer's machine, native PHP (no Docker) | `siakad_<name>` | — |
| Staging | VPS, Docker | `siakad_staging` | pipeline, on merge to `staging` |
| Production | VPS, Docker | `siakad` | manual, by the maintainer, from `main` |

Local is native on purpose: fewer moving parts per developer. Docker exists to make staging and
production identical, not to run on a laptop. Steps in [`deployment.md`](deployment.md).

## Deliberate omissions

No SPA frontend, no separate API service, no Redis, no queue outside the database, no
microservices. One application and one database are enough for the scope; adding a moving part
means adding a failure mode and a deployment step the team has to maintain for five weeks.
