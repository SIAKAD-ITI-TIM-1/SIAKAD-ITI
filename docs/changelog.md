# Changelog

Notable changes to this repository. Format follows [Keep a Changelog](https://keepachangelog.com/);
versions follow the five-week plan, not semantic versioning — `0.x` while no module is complete,
`1.0` when the R5 scope is accepted.

## [Unreleased]

### Added

- M06, attendance per meeting (FR-T1-011, ERD T15): `attendances` with `GET /attendances` and
  `PUT /attendances/{attendanceId}`. Neither a meeting nor a row has an endpoint that creates it, so
  the sheet is opened from the read by a caller who may record — one row per student on the class's
  plan, ALPA with `recorded_by` null until somebody writes a status. Reading is narrowed by the
  permission's scope: a student's own record, a lecturer's classes, an administrator's programmes.
- M05, the lecturer questionnaire (FR-T1-026, ERD T20): `questionnaires` with
  `GET /questionnaires` and `POST /questionnaires/{questionnaireId}/submit`. Because the contract
  has no create endpoint, the first read opens one PENDING row per (lecturer, course, period) on
  the caller's plans and the unique key makes the repeat harmless. Fifteen items of 1–4 are
  required, each exactly once, and the score is their average — two decimals in the column, the
  integer the contract types. Both operations answer the caller's own data only, and the gate that
  holds grades closed until every questionnaire of the period is filled (BR-T1-012) is still to be
  wired.
- The scope a code carries now filters rows, not only permits them. `RowReach` turns the
  matrix's scope plus the assignment's `role_user_unit_id` into the study programmes a list may
  read: `/students` answers the caller's own record and the students of the classes they teach at
  SELF, the students of those programmes at STUDY_PROGRAM, every programme under the unit at
  FACULTY, and every row at UNIVERSITY; `/courses` and `/classes` are narrowed by programme only,
  because a KRS is filled from them and a SELF scope there would hide the classes a student is
  choosing between. `/grades`, `/leaves`, `/supporting-activities`, and `/schedules` follow the
  same reach — grades and meetings through the course of the class, leave requests and supporting
  activities through the student — and `grades.input` publishes and locks inside the programme the
  class belongs to. An assignment without a unit still reads every row: the write path has refused
  one since #200, so what remains is data written before that rule.
- The six authority paths of CR-2026-10 Paket A are live (issue #168), all `SUPERADMIN` only:
  `GET`/`POST /roles`, `PUT`/`DELETE /roles/{roleId}`, `GET /permissions`,
  `PUT /roles/{roleId}/permissions`, and `GET`/`POST /users/{userId}/roles` with
  `DELETE /users/{userId}/roles/{roleUserId}`. With them, a role can be created, given permissions
  with scopes, and assigned to a person for one study programme — all through the API, with no
  deploy. The matrix endpoint takes the whole matrix rather than a diff, so two screens cannot
  disagree about who may publish grades; an empty `items` retires a role without deleting it. A
  role is deleted only when nobody holds it, its slug never moves, and an assignment carries a unit
  exactly when the role's codes reach a study programme — refused with 422 naming `unitId`
  otherwise (ERD integrity rule 26). Every mutation writes one `audit_logs` row with the value
  before and after.
- The role → permission matrix is stored as rows: `role_permission` (ERD T51) holds the 299 pairs
  the contract grants, each with the scope that code reaches for that role — SELF for `STUDENT`
  and `LECTURER`, STUDY_PROGRAM for the advisor, the head of programme, and `ADMIN_PRODI`, and
  UNIVERSITY for `BAAK` and for the audit log and RBAC codes whoever holds them. The scope sits
  per row because `krs.view` reaches differently by role (CR-2026-10, correction 1). The pair
  index and a check constraint keep the matrix from being written twice or holding a fifth scope.
- `role_user` accepts a unit: `role_user_unit_id` lets one role be held for one study programme,
  `role_user_assigned_by` records who assigned it, and the unique key becomes (user, role, unit)
  with `nulls not distinct` — a plain unique index would let the same role be assigned twice with
  no unit. The primary key stays `ru_`.
- Dynamic RBAC's role side: `roles` gained `role_display_name`, `role_is_system`, `role_is_preset`,
  and `role_description`, and `SUPERADMIN` becomes the eighth built-in role, with only
  SUPERADMIN, STUDENT, and LECTURER marked as system slugs that cannot be deleted or renamed.
- The permission catalogue is stored as rows: `permissions` (ERD T50) holds one row per code
  of `config/permissions.php` — 101 codes over the 113 operations of contract v1.13 — written
  by `PermissionSeeder` with `upsert`, so a second run changes no id and no creation time.
  `permission_group` is the part before the dot and `permission_label` reads from it, so the
  admin matrix (issue #169) does not need a second hand-typed list. Nothing reads the table
  yet: authority still comes from `role_user`, so this migration cannot change an answer a
  running endpoint gives. CR-2026-10 Paket A, issue #168.
- Supporting activities: `supporting_types` (ERD T30) and `supporting_activities` (ERD T31)
  with `GET`/`POST /supporting-activities`, so KKN, kerja praktek, PKM, competitions, and
  student activities have a table and an endpoint. A student records and reads their own
  rows; `ADMIN_PRODI` reads every row and is answered 422 naming `studentId` when posting,
  because the contract gives the input no student field. The same decree twice for one
  student, type, and period answers 422 naming `decreeNumber` instead of doubling the row.
  Only the five types the reference system shows are seeded (A01, A02, A13, A14, A15);
  A03..A12 never appeared in the pages that were inspected. FR-T1-035, SRS 8.3.
- BR-034 is enforced on `POST /krs/{krsId}/items`: a course whose prerequisites are not
  passed is refused 422 naming `classId` and the course that is missing. The rule reads the
  rows `course_prerequisites` holds and asks `GradeReader` for the best locked letter, so a
  course taken twice is judged on the pass and not on the failure before it. Issue #166.
- `GET /semester-status`, `GET /retakes`, and the `isRetake` filter on `GET /classes` (issue
  #144): a retake is a course whose best locked grade does not pass, so the filter reads the
  caller's own record and answers 422 naming `isRetake` when a staff account asks for it. The
  semester status answers the running semester with its credits, IPS, IPK, and a null advisor
  slot until `student_periods` exists. FR-T1-013, FR-T1-036.
- `grades` (ERD T19) and `GET /grades`: one row per student and class, carrying the attempt
  number a repeated course counts. The row is opened in DRAFT when the advisor validates the
  plan and withdrawn when that validation is cancelled, unless a lecturer already wrote a
  score in it. Reading is scoped: a lecturer sees the classes they teach, `ADMIN_PRODI`
  every row, and a student only their published rows with the letter held back until it is
  locked (FR-T1-058 AC 1). FR-T1-012; the arithmetic and the publish/lock steps follow.
- `/auth/me` answers an additive `permissions` array: the union of permission codes the
  caller's roles carry. The catalogue lives in `config/permissions.php`, where all 97
  operations of the contract have a code and every code names the roles the contract gives
  it; `roles` keeps its shape, nothing is cached, and a test compares both maps with
  `docs/openapi.yaml`. CR-2026-10 Fase 0, issue #167.
- `classes.class_parallel_code` is reachable through the API: `POST /classes` accepts the A/B
  half as `classParallelCode` (omitted means both halves; a value outside the enum is 422) and
  `Class` answers it back. Until now the column could only be filled by SQL, so the NRP parity
  rule BR-030 had nothing to read in a real class. CR-2026-12, issue #176, with a test that
  drives the parity gate using a class the endpoint created.
- Leave, in three levels: `leave_requests` (ERD T47) with `GET`/`POST /leaves` and
  `POST /leaves/{leaveId}/approvals`. The chain runs advisor, head of programme, then academic
  affairs; a stage that arrives before its turn answers 422 naming `stage`, a rejection stops
  the chain and keeps its note, and only the third approval changes the student's record to
  `CUTI`. A student reads and files only their own; the three approving roles read every
  request until `student_periods` can narrow an advisor to their advisees. FR-T1-060, SRS
  FR-053.
- The timetable: `schedules` (ERD T14) with `GET /schedules`, one row per meeting of a class,
  unique on (class, date, start) so one class cannot sit in two places at once. A student reads
  the meetings of the classes on their own plan, a lecturer or advisor the classes they teach,
  and `ADMIN_PRODI` the whole running period. `GET /classes` answers the `hasSchedule` filter it
  has always declared (issue #143). T-18.
- Advisor approval on a plan: `POST /krs/{krsId}/advisor-approval` records who approved an
  above-semester course (BR-031) or a class outside the NRP parity (BR-030) and when, and
  rejecting takes an earlier approval away again. T-45, FR-T1-057.
- The gates that decision unlocks: `POST /krs/submit` answers 409 `STATE_CONFLICT` while a plan
  carrying an above-semester course and no approval is submitted (BR-031), and
  `POST /krs/{krsId}/items` refuses a class from the other NRP half in semesters 1-4 with 422
  unless the plan is already approved (BR-030). T-45, FR-T1-056.
- Prerequisites: `course_prerequisites` (ERD T49) with `GET`, `POST`, and `DELETE` on
  `/courses/{courseId}/prerequisites`, so BR-034 finally has a table to be recorded in. Every
  contract role may read it, `ADMIN_PRODI` writes, a repeated pair is 409 `DUPLICATE_RESOURCE`,
  and a course that requires itself or closes a one-step loop is 422 `VALIDATION_ERROR`. The
  enforcement inside KRS arrives with M04, when the grades table it compares against exists.
  CR-2026-09.1.
- The contract copy in `docs/openapi.yaml` is regenerated from the SIA-API-INT-T1 **v1.8** docx:
  **75 paths, 97 operations**, plus the `CoursePrerequisite` and `CoursePrerequisiteInput` schemas
  and the `coursePrerequisiteId` path parameter. `script/buat_openapi_t1.py` now counts paths and
  operations from the contract catalogue instead of stating them in prose, which had gone stale at
  "73 endpoint (93 operasi)", and it answers 201 for a POST on a nested collection.
- `studentId` on `GET /krs` and `GET /krs/history`: an `ACADEMIC_ADVISOR` or `ADMIN_PRODI`
  reads the plan of the student they name, a student who names somebody else is refused 403, and
  a staff read never opens a draft. CR-2026-08.3, issue #125.
- `GET /students/{studentId}/photo` answers the stored file itself, not the envelope, so a photo
  uploaded to the private disk can finally be displayed: `ADMIN_PRODI` for any record, a student
  only their own, 404 when the record has no photo. CR-2026-08.1, issue #154.
- `classes.class_system` with the enum `class_system` (`REGULER`, `KARYAWAN`, `MBKM`, default
  `REGULER`), so the `classSystem` filter the contract has always declared finally has a column.
  `GET /classes` filters by it (a value outside the enum is 422), `POST /classes` accepts it as an
  optional `ClassInput` field, and `Class` answers it back. CR-2026-08.4, issue #145.
- Repository documentation: `AGENTS.md`, `CLAUDE.md`, and `docs/` (architecture, schema,
  configuration, deployment, security, roadmap, API contract).
- GitHub issue board: 51 user stories and 95 tasks from the product backlog, grouped into five
  weekly milestones.
- M01 identity schema: `users`, `roles`, and `role_user` tables with the seven contract roles
  and the prefixed string user key the API contract uses.
- `POST /api/v1/auth/login` issues a Sanctum bearer token valid for 43,200 seconds and answers in
  the contract envelope; wrong credentials, unknown identifiers and inactive accounts all get the
  same `AUTHENTICATION_FAILED` answer, and attempts are rate limited.
- `POST /api/v1/auth/logout` revokes the token that carried the request; other devices stay
  signed in.
- `POST /api/v1/auth/change-password` replaces the password and revokes every other token, so a
  stolen token stops working while the caller keeps their session.
- Audit trail: `audit_logs` (ERD T46) stores one row per sign-in, failed sign-in, and password
  change through `App\Services\AuditService`. A failed sign-in keeps the actor column empty and
  stores a keyed hash of the identifier, so the table never holds a NIM, NIDN, password, or token.
- `GET /api/v1/audit-logs` reads that trail for `ADMIN_PRODI` only, newest first, with filters
  for action, entity, entity id, actor, and a date range, plus the standard pagination meta. The
  contract copy in `docs/openapi.yaml` moves to SIA-API-INT-T1 v1.6 (73 paths), which is the
  version that declares this path.
- M03 KRS schema and readings: `krs` (one plan per student and academic period, with the credit
  limit stored on the row) and `krs_items`. `GET /api/v1/krs` opens the draft on the first read,
  because the contract has no create endpoint, and `GET /api/v1/krs/history` lists every period
  newest first. The limit is the tiered rule from CR-2026-01.1.
- `POST /api/v1/krs/{krsId}/items` and `DELETE /api/v1/krs/{krsId}/items/{krsItemId}` fill a draft
  plan: a repeated class answers 409, a class from another period 422, a plan over its credit limit
  422 (`Batas SKS terlampaui`), and a plan that is no longer a draft 409. Credits and the
  above-semester flag are recomputed from the items after every change.
- `POST /api/v1/krs/submit` hands a draft to the advisor: an empty plan answers 422, a period
  outside its KRS phase or a plan already sent answers 409, and a successful submit locks the plan
  against further changes. The contract declares neither 409 nor 422 on this path; issue #124 holds
  that gap.

### Changed

- The grade gate of BR-T1-012 is enforced (FR-T1-026 AC 6): a period whose questionnaires are not
  all answered is closed. The set that has to be answered comes from the plans — `krs_items` joined
  to `classes`, deduplicated by lecturer and course, the exact pair the PENDING rows are opened for
  — because reading the list is what creates those rows, and a student who never opened it must not
  pass the gate on an empty table. `GET /grades` answers `lockedByQuestionnaire: true` for such a
  period and withholds the letter, the point, the weight, and the component scores. `GET /khs`
  keeps the course rows (the student took them) with `null` letter, point, and weight, a `null`
  IPS, and an IPK built from the open periods only, so the cumulative pair cannot be read as a side
  door. `ResultsService` applies the same filter to every reading it serves — transcript, progress,
  semester status, retakes — and staff are unaffected: the lecturer behind the class and the
  administrator still read the numbers. A period with no class behind it owes nothing and stays
  open.

- The demo accounts carry the unit the rule demands (CR-2026-10): `ADMIN_PRODI`, `KAPRODI`,
  `ACADEMIC_ADVISOR`, and `MBKM_ADVISOR` are seeded for Teknik Informatika (unit `55201`) instead
  of with no unit, while `BAAK` stays unit-less because its scope is the university. Signing in as
  the demo administrator now shows one programme's rows rather than the whole institute, which is
  what the scope has meant since #204–#206. `DemoIdentitySeeder` writes `role_user` itself —
  `roles()->sync()` cannot express `role_user_unit_id` — with ids derived from the identifier, so
  re-seeding updates the same rows and removes a role it no longer names. A deploy runs
  `migrate` and not `db:seed`, so applying this to an existing environment means
  `php artisan db:seed --class=DemoIdentitySeeder --force` there.
- The scope a permission carries is applied, not merely stored: `NarrowsByScope` reads
  `role_permission.role_permission_data_scope` and the row-reading services ask it instead of
  comparing role names. A wide `students.view_record`, `krs.view`, `schedules.view`, `grades.view`,
  `supporting_activities.view`, or `leaves.view` reads every row; SELF reads the caller's own
  record, the classes they teach, or the plan they own. `STAFF_ROLES` and the ADMIN_PRODI
  comparisons are deleted from those paths, so a role an admin creates narrows like the built-in
  one it copies. One visible consequence: a lecturer who is not also an advisor is refused 403 on
  another student's record, where the old role list let them read it.
- `schedules.view` reaches SELF for ACADEMIC_ADVISOR and wide for ADMIN_PRODI, so the seeded scope
  needed a per-pair exception: the column is per row so a code can reach differently for two roles,
  and without it an advisor who also lectures would read every class in the faculty.
- Authorization is a permission, not a role. Every one of the 57 routes asks for a code with
  `can:` (`krs.submit`, `students.view_record`, `audit_logs.view`, …), and
  `App\Support\PermissionGate` answers from `role_user` → `role_permission` → `permissions` on
  every request — nothing cached, so a permission taken from a role stops working on the next
  call. `EnsureRole` and the `role:` alias are gone. `/auth/me`, `/auth/logout`, and
  `/auth/change-password` stay open to any signed-in caller: they are identity operations, and a
  custom role has to be able to use them.
- Two answers changed with the switch, both toward the contract: `GET /retakes` and
  `GET /semester-status` no longer admit `BAAK`, because their codes were never granted to it;
  and `SUPERADMIN` reads neither the audit log nor master data, since its bypass stops at `rbac.`
  (CR-2026-10 §9 decision 1).
- `FORBIDDEN_ACCESS` keeps the contract's wording while the decision behind it becomes a
  permission. Laravel turns `AuthorizationException` into Symfony's `AccessDeniedHttpException`
  before a renderer sees it, so both shapes are mapped to the envelope.
- `tests/TestCase` seeds the catalogue and the matrix before every test that has the tables,
  because the gate reads rows: without that, every endpoint test would be answered 403.
- The contract copy in `docs/openapi.yaml` is regenerated from the SIA-API-INT-T1 **v1.13** docx:
  **85 paths, 113 operations** — the RBAC catalogue (`/roles`, `/roles/{roleId}`,
  `/roles/{roleId}/permissions`, `/permissions`, `/users/{userId}/roles`,
  `/users/{userId}/roles/{roleUserId}`), the two-way KRS messages, the thesis supervisors, and
  the consultation conversation; the `Role`, `RoleInput`, `RoleUpdate`, `Permission`,
  `RolePermissionItem`, `RolePermissionMatrix`, `RolePermissionMatrixInput`, `RoleAssignment`,
  `RoleAssignmentInput`, `KrsMessage`, `KrsMessageInput`, `ThesisSupervisor`,
  `ThesisSupervisorInput`, `ConsultationMessage`, and `ConsultationMessageInput` schemas; the
  `permissions` field on `User`; the `userId`, `roleId`, `roleUserId`, `thesisId`, and
  `thesisSupervisorId` path parameters; and the `prm_`, `rpm_`, `mnp_`, `tsv_`, and `csm_`
  prefixes. Documentation only: the RBAC tables and the six RBAC routes arrive with issue #168.
- Class capacity (CR-2026-10 Paket B): `classes.class_quota` (nullable — empty means no limit) and
  `classes.class_enrolled_count`. A seat is taken at `POST /krs/submit`, not while the plan is a
  draft; a full class answers 422 `VALIDATION_ERROR` with `details[].field = items` and the course
  codes, and the plan stays a draft. `GET /classes` answers `classQuota` and `classEnrolledCount`,
  and `POST /classes` accepts an optional `classQuota`.
- `POST /krs/{krsId}/validate` and `POST /krs/{krsId}/unvalidate` (US-T1-013): an advisor validates
  a submitted plan, and cancelling returns it to DRAFT and gives the seats back. Both are 409 when
  the plan is not in the expected state.
- The administrative role is **`ADMIN_PRODI`** instead of `ADMIN_ACADEMIC` (CR-2026-11). The
  old name promised university-wide administration while the work stops at the study programme,
  and it read like the same thing as `SUPERADMIN`, which is a different kind of role: RBAC only,
  and it cannot touch grades. Routes, middleware, request classes, the demo seeder, and every
  test use the new name, and migration `2026_12_03_0003` renames the stored row and moves
  `role_user` to the new key. Authority does not change: same permissions, same endpoints, same
  75 paths and 97 operations.
- `POST`, `PUT`, and `DELETE /api/v1/lecturers` let `ADMIN_PRODI` write lecturer records. Creating
  one writes the account, its `LECTURER` role, and the record in one transaction, with the same
  optional `password` rule students use; a NIDN already taken answers 409. An edit may rename the
  NIDN and keeps the account identifier and name in step. Deleting a lecturer who still teaches a
  class answers 409 `STATE_CONFLICT`.
- `GET /api/v1/lecturers` (filters for unit, status, and search, with pagination) and
  `GET /api/v1/lecturers/{lecturerId}` read lecturer records for every contract role. The status
  filter accepts the contract wording (`aktif`, `non_aktif`) as well as the codes the database stores
  (`AKTIF`, `NON_AKTIF`).
- `POST`, `PUT`, and `DELETE /api/v1/students` let `ADMIN_PRODI` write student records. Creating
  one writes the account (`users`), its STUDENT role, and the record in one transaction; a NIM that
  is already a student or an account identifier answers 409. The contract's `StudentInput` has no
  password, so an optional `password` was added: with it the account starts active, without it the
  account is created inactive with an unknown secret. Deleting a student who already has a KRS
  answers 409, and `advisorLecturerId` is refused with 422 until `student_periods` (M04) gives the
  relation a home.
- `GET /api/v1/students` and `GET /api/v1/students/{studentId}` read student records in the
  contract's `Student` shape: list filters for programme, entry year, academic status, and search,
  with pagination, and the "own data only" rule for the student role. The academic status is
  translated between the contract vocabulary (`ACTIVE`, `CUTI`, `NON_ACTIVE`) and the codes the
  database stores (`AKTIF`, `CUTI`, `NON_AKTIF`). `advisorLecturerId` is null until the advisor
  relation has a table.

- `GET /classes` without `academicPeriodId` answers the active period only, because the contract
  describes the endpoint as "the classes offered in the running period". The parameter still takes a
  comma list, so a closed period can be read on purpose.
- One message vocabulary across the API. A success answer carries the English wording the
  contract shows in its envelope examples — "Data retrieved successfully" for one object,
  "List retrieved successfully" for a list, and the sentence an endpoint example gives, such
  as "Active academic period retrieved" and "Class created successfully". Error answers stay
  Indonesian, with a type from the contract list. A failed sign-in now names the password
  field, as the contract example does. `tests/Feature/LEnvelopeMessageTest.php` holds the rule.
- `PUT /api/v1/students/{studentId}/photo` and `DELETE /api/v1/students/{studentId}/photo`
  complete FR-T1-018: the upload takes one image of at most 1 MB (JPEG, PNG, or WebP), keeps
  it on the private disk so it is never reachable under `/storage`, replaces the previous file
  instead of adding a second one, and answers the contract's `PhotoResult`. The delete answers
  204 whether or not a photo was there. `ADMIN_PRODI` may change any record, a student only
  their own; both changes leave one audit row (`student.photo_updated`, `student.photo_removed`).
  `GET /api/v1/auth/me` already carried the roles from T-08, so nothing changed there.

### Fixed

- A single-record read now applies the same reach its list does: `GET /students/{studentId}`,
  the photo paths, and `GET /krs`/`GET /krs/history` with a named `studentId` answer 403 for a
  record outside the programmes the caller's scope reaches. Before, a STUDY_PROGRAM scope was
  read as "every row", so a caller narrowed to one programme could list one row and open
  another — found on staging after #204, with a programme-scoped account reading the Sistem
  Informasi student while the list answered only Teknik Informatika.
- `GET /courses` and `GET /classes` accept `semester` 1–14, the same window `POST /courses` has
  always accepted. The list filters stopped at 8, so a course created in semester 9 could be
  searched for and edited but never listed by the filter that exists for it (#156).
- Documentation numbers that had drifted from the code and the contract: `docs/openapi.yaml` is
  contract v1.6 with 73 paths and 93 operations (not v1.5 / 72 / 92), the backlog is 95 tasks and
  641 hours (not 94 / 637), and the links inside `docs/architecture.md` pointed at `docs/docs/...`
  instead of their neighbours.
- Three facts the code already enforced but no document stated, found by an end-to-end pass over
  all 34 live routes on staging: sign-in is limited to six attempts a minute per client **and** per
  identifier, every signed-in read leaves one audit row (`<entity>.viewed`, query keys only), and a
  photo upload reaches its `PUT` route as `POST` with `_method=PUT` because PHP fills `$_FILES` for
  POST bodies only — the bytes go to the private disk, never under `public/`.

## [0.1.0] — 2026-11-29

### Added

- Laravel 13 application skeleton with Blade, Tailwind CSS 4, and Vite 8.
- PostgreSQL 18 as the only database driver, in local, staging, production, and CI.
- Multi-stage Docker image: assets, production vendor, nginx plus php-fpm on port 8080.
- `compose.yaml` with `app` and `queue` services running from the same image.
- CI on pull requests to `main` and `staging`: Pint style check, PHPUnit against PostgreSQL 18,
  and a production asset build.
- CI now also audits the locked PHP dependencies and builds the Docker image, so a broken image
  or a known vulnerable package fails on the pull request instead of during a deploy.
- A test asserts that every registered `api/v1` route exists in `docs/openapi.yaml`, and a
  workflow refuses a pull request that edits an already merged migration or adds more than one.
- Issue templates, pull request template, `CODEOWNERS`, and `CONTRIBUTING.md`.

### Fixed

- Docker image no longer installs a bundled opcache extension twice.
- Production dependency manifest is regenerated before the vendor layer is copied.
- The `queue` service no longer inherits the HTTP health check — it has no web server.

## Earlier

Work before 2026-11-29 was documentation only: requirements, ERD, API contract, product backlog,
and the five-week plan. Those documents live with the team's planning material, not in this
repository, because a second copy of a long document drifts from the first one.
