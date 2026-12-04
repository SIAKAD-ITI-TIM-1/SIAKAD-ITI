# AGENTS.md

Instructions for AI coding agents (Hermes, Claude Code, Codex, or anything else) working in
this repository. Project facts — stack, commands, Docker image, test setup — live in
[`CLAUDE.md`](CLAUDE.md) and [`README.md`](README.md); read those first. This file holds the
rules that must not be broken.

## Hard rules

- **Never push to `main` or `staging`.** Work on a branch, open a pull request, squash merge.
  Branch pattern: `<type>/<module>-<slug>`, for example `feat/M03-krs-items`. No owner name
  in the branch — the author shows in the commit and the pull request.
- **Never commit secrets.** `.env` stays local and is git-ignored. `.env.example` is the only
  reference and every value in it is empty. No tokens, passwords, keys, or real hostnames in
  code, tests, fixtures, docs, or commit messages.
- **Never edit a migration that is already merged.** Add a corrective migration instead.
  One migration per pull request, named with the module prefix
  (`2026_12_01_0001_m03_create_krs_tables.php`). Expand before you contract: no dropping or
  renaming columns in the same change that stops writing to them.
- **Do not deploy.** Staging and production are deployed manually by the backend maintainer.
  Commit and open a pull request; stop there.
- **Do not run `migrate:fresh` against anything but your own local database.**

## Conventions

- Commits: Conventional Commits, English, imperative mood, module scope in parentheses —
  `feat(M03): add KRS item endpoint`.
- Code, commits, pull requests, issue titles, and every file in this repository are written in
  English. Team chat stays in Indonesian.
- Database column names carry the full table name as prefix (`bills.bills_status`,
  `krs_items.krs_items_class_id`). This comes from change request CR-2026-05 and is not
  optional — see [`docs/schema.md`](docs/schema.md).
- API responses use one envelope and one error-type vocabulary. Details in
  [`docs/architecture.md`](docs/architecture.md) and [`docs/security.md`](docs/security.md).
  The contract in [`docs/openapi.yaml`](docs/openapi.yaml) is authoritative for paths, payloads,
  and status codes.
- Business rules live in a service class, not in a controller, a Blade template, or a model
  observer. A page and its API endpoint must call the same service, so the two never disagree.

## Workflow expected of an agent

1. Read the GitHub issue you are working on. It carries the acceptance criteria.
2. Read the parts of the codebase you are about to change. Do not guess file contents.
3. Run `./vendor/bin/pint --test` and `php artisan test` before you call the work finished.
4. Open a pull request of 100–400 changed lines. Above 600 lines, split it.
5. If you find a problem outside your issue — a contradiction between documents, a missing
   rule, a broken assumption — open a new GitHub issue instead of fixing it silently inside
   your pull request.

## Current state

What exists today, in one screen. The dated list lives in [`docs/changelog.md`](docs/changelog.md);
this section only answers "what can I build on without writing it first".

- **M01 identity and auth** — `users`, `roles`, `role_user`, the four `/auth/*` endpoints, Sanctum
  tokens, and the permission gate: every route asks for a permission code with `can:`, and
  `App\Support\PermissionGate` answers from `role_user` → `role_permission` → `permissions` on
  every request, with no cache. Student records are readable
  through `GET /students` (staff roles) and `GET /students/{studentId}` (also the student behind the
  record), and writable by `ADMIN_PRODI` through `POST`, `PUT`, and `DELETE`: creating a student
  writes the record and its account in one transaction, with an optional `password` that decides
  whether the account starts active. `advisorLecturerId` answers null and is refused on write until
  `student_periods` exists — the ERD keeps the advisor there, and that table belongs to M04. A
  profile photo can be uploaded (one image, at most 1 MB, JPEG/PNG/WebP) and removed through
  `PUT`/`DELETE /students/{studentId}/photo`; the bytes stay on the private disk and the upload
  answers the contract's `PhotoResult`. Clients send the upload as POST with `_method=PUT`, because
  PHP only fills `$_FILES` for POST bodies.
  Paket A of CR-2026-10 has started at the schema level. `roles` gained its display name, the
  preset flag, a description, and the three undeletable slugs, and `SUPERADMIN` is the eighth
  built-in role; `role_user` gained the unit an assignment applies to — one role once per unit,
  `nulls not distinct` — and who handed it out. `permissions` (ERD T50) holds the 101 codes
  `config/permissions.php` names, and `role_permission` (ERD T51) the 299 pairs the contract
  grants with the scope each one reaches. Every route now asks for a code with `can:` instead of
  naming a role, and `SUPERADMIN` reaches only `rbac.` — so it reads no audit log and no master
  data. `GET /retakes` and `GET /semester-status` lost `BAAK`, which the route allowed and the
  contract never gave it. `tests/TestCase` seeds the catalogue and the matrix before every test
  that has the tables, the same way `db:seed` fills a deployed environment.
  The six authority paths of Paket A exist too, all of them `SUPERADMIN` only: `GET`/`POST /roles`,
  `PUT`/`DELETE /roles/{roleId}`, `GET /permissions`, `PUT /roles/{roleId}/permissions` (the whole
  matrix in one call, scope included), and `GET`/`POST /users/{userId}/roles` with
  `DELETE /users/{userId}/roles/{roleUserId}`. A role is deleted only when nobody holds it, a
  system slug never moves, and an assignment carries a unit exactly when the role's codes reach a
  study programme — refused with 422 naming `unitId` otherwise. Every mutation writes one
  `audit_logs` row with the value before and after.
  The scope a code carries is applied, not just stored: `App\Support\Concerns\NarrowsByScope` asks
  the matrix how far a caller's code reaches, and the row readers use it — SELF reads the caller's
  own record or the classes they teach, a STUDY_PROGRAM or FACULTY scope the rows of the programmes
  the assignment names (a faculty reaches every programme under it), and UNIVERSITY every row. The
  same reach answers a single record, so a page and a detail cannot disagree.
  `STAFF_ROLES` and the `role_name` comparisons are gone from those paths, so a role an admin
  creates narrows exactly like the built-in one it copies.
  The scope now filters rows, not just permits them: `RowReach` turns the matrix's scope plus the
  assignment's `role_user_unit_id` into the study programmes a list may read, and every list that
  carries a programme applies it — `/students`, `/courses`, `/classes`, `/grades`, `/leaves`,
  `/supporting-activities`, and `/schedules`. Programme scope keeps that programme's rows, faculty
  scope walks the unit tree to every programme under it, university scope narrows nothing, and SELF
  lists the caller's own record, the students of the classes they teach, or the plan they filled.
  The catalogue endpoints (`/courses`, `/classes`) are narrowed by programme only, never by SELF,
  because a KRS is filled from them; `grades.input` publishes and locks inside the programme the
  class belongs to. An assignment without a unit still reads every row: the write path refuses such
  an assignment since #200, so the case is legacy data rather than a state to design for.
  The demo accounts carry the unit the same rule demands: `ADMIN_PRODI`, `KAPRODI`,
  `ACADEMIC_ADVISOR`, and `MBKM_ADVISOR` are seeded for Teknik Informatika, `BAAK` is not (its
  scope is the university), so signing in as the demo administrator shows one programme.
  One authority rule is still written as a role name and cannot be a code without a change request:
  the three-stage leave chain (`leaves.approve` is one code, the stage decides whose turn it is).
- **M02 master data** — study programmes, curricula, courses, classes, academic periods. Every role
  reads; `ADMIN_PRODI` writes. `GET /classes` answers the active period when no period is named,
  takes comma-separated filter values, and reads every declared filter except `isRetake`, which
  waits for the grades table (issue #144). `POST /classes` accepts the A/B half
  (`classParallelCode`, CR-2026-12) and the answer carries it back. Lecturer records are
  readable through
  `GET /lecturers` (filters for unit, status, search) and
  `GET /lecturers/{lecturerId}`, and writable by `ADMIN_PRODI` through `POST`/`PUT`/`DELETE`:
  creating one also writes the account, and deleting one who still teaches a class answers 409.
- **M03 KRS** — `krs`, `krs_items`, `GET /krs` (the draft is opened by the first read, because the
  contract has no create endpoint), `GET /krs/history`, `POST`/`DELETE` on `/krs/{krsId}/items` with
  the credit limit and duplicate checks, and `POST /krs/submit` with the window check. The limit
  follows CR-2026-01.1 and is stored on the plan. The advisor side (validate, unvalidate, advisor
  approval) is there, and an advisor can name the student whose plan they read (#125).
  `GET /schedules` reads the meetings of the classes on the caller's own plan, of the classes a
  lecturer teaches, or of the whole running period for the academic administrator; the meeting
  table arrived with T-18.
  `GET`/`POST /leaves` and `POST /leaves/{leaveId}/approvals` carry the three-level leave chain
  (FR-T1-060): the advisor, then the head of programme, then academic affairs, and only the
  third approval marks the student `CUTI`.
- **M04 grades** — `grades` (ERD T19) with `GET /grades`, and the two unique keys that keep a
  repeat course and a single class apart. A row is opened in DRAFT when the advisor validates
  the plan, and withdrawn with that validation when no score was written yet. A student reads
  only their own published rows, with the letter held back until it is locked (FR-T1-058 AC 1);
  the arithmetic, the publish/lock steps, KHS, transcript, progress, semester status, and
  retakes are all there, and `GET /classes?isRetake=true` reads the caller's own failed
  courses (issue #144). A retake is a course whose best locked grade does not pass.
- **M05 questionnaire** — `questionnaires` (ERD T20) with `GET /questionnaires` and
  `POST /questionnaires/{questionnaireId}/submit`. The contract has no create endpoint, so the
  first read opens one PENDING row per (lecturer, course, period) on the caller's plans, and the
  unique key makes the repeat harmless. Fifteen items of 1–4 are required, each answered exactly
  once; the score is their average, kept to two decimals in the column and answered as the integer
  the contract declares (FR-T1-026). Both operations answer only the caller's own data, so an
  account without a student record gets an empty page. The grade gate of BR-T1-012 is wired, and it
  is wired from the plans: reading the list is what opens the PENDING rows, so the set that has to
  be answered is computed from `krs_items` joined to `classes` and deduplicated by lecturer and
  course — a student who never opened the list must not pass the gate on an empty table.
  `GET /grades` answers `lockedByQuestionnaire` and withholds the number; `GET /khs` keeps the
  course rows with `null` letters, no IPS, and a cumulative pair built from the open periods only.
  Every reading in `ResultsService` goes through the same filter, so the transcript, the progress,
  the semester status, and the retake list cannot leak a closed period by another door; staff are
  unaffected, and the lecturer behind the class still reads the number.
- **M06 attendance** — `attendances` (ERD T15) with `GET /attendances` and
  `PUT /attendances/{attendanceId}`. The contract creates neither a meeting nor a row, so the sheet
  is opened from the read: a caller who may record asks for one meeting (`classId` +
  `meetingNumber`) and one row per student on that class's plan appears, ALPA with `recorded_by`
  null — the four statuses have no "not yet", and `recordedBy` is what a page reads as "belum
  dicatat". Reading is narrowed: a student sees their own record, a lecturer the classes they
  teach, an administrator the programmes their assignment names.
- **L cross-cutting** — the response envelope and error vocabulary, the contract test that keeps
  routes and `docs/openapi.yaml` in step, the audit trail (`audit_logs`,
  `App\Services\AuditService`, `GET /audit-logs` for `ADMIN_PRODI`), and one JSON log line per
  request.
  `/auth/me` also answers the permission codes the caller's roles carry, read from
  `config/permissions.php` where all 97 contract operations have a code (CR-2026-10 Fase 0).
- **No Blade page exists yet.** `resources/views` still holds only `welcome.blade.php`, so `/`
  answers the framework page. Frontend work starts with sign-in and profile.
