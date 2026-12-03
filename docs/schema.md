# Database schema

PostgreSQL 18. One database per environment. The schema is 48 tables, defined in the ERD that
accompanies the SRS; this document is the working summary for people writing migrations.

## Naming rules

- Tables are plural, snake_case: `study_programs`, `krs_items`, `audit_logs`.
- **Every column is prefixed with the full table name.** `bills` has `bills_id`, `bills_status`;
  `krs_items` has `krs_items_krs_id`, `krs_items_class_id`. Foreign keys use the same prefix plus
  the referenced column. This rule comes from CR-2026-05 and applies to new tables without
  exception.
- Primary keys are strings with a short prefix (`std_`, `crs_`, `sp_`, `cur_`) unless the table
  is a pure join table.
- Table `supporting_types` was renamed from `supporting_activity_types` so its primary key and
  foreign keys do not collide.
- Every table has a unique key or an index: 32 unique keys and 16 plain indexes across the 48
  tables. When you add a table, add the constraint or index in the same migration.

## Tables by domain

| Domain | Tables |
|---|---|
| Organization and curriculum | `units`, `study_programs`, `curricula`, `curriculum_courses`, `courses` |
| People and access | `users`, `roles`, `role_user`, `lecturers`, `students`, `study_programs` |
| Academic periods and classes | `academic_periods`, `classes`, `schedules`, `academic_events` |
| KRS | `krs_windows`, `krs`, `krs_items`, `krs_messages` |
| Grades and results | `grades`, `questionnaires`, `student_periods`, `attendances` |
| Leave | `leave_requests` |
| Finance | `bills`, `payments` |
| Letters | `letter_types`, `letters` |
| Activities | `activities`, `activity_evidences`, `supporting_activities`, `supporting_types`, `prestige_levels`, `prestige_ranks` |
| Consultation | `consultations` |
| Final project | `theses`, `thesis_proposals`, `yudisium_applications` |
| MBKM | `mbkm_activities` |
| Information | `announcements`, `notifications`, `forums`, `forum_posts`, `help_documents`, `release_notes`, `modules`, `menus`, `device_tokens` |
| Cross-cutting | `audit_logs` |

## Audit log

`audit_logs` is append-only. The application inserts rows and nothing updates or deletes them, so
there is no write endpoint behind this table. Columns follow the ERD: `audit_log_id` (prefix
`aud_`), `audit_log_user_id`, `audit_log_action`, `audit_log_entity`, `audit_log_entity_id`,
`audit_log_changes` (json), `audit_log_ip`, `audit_log_created_at`. Two indexes:
(`audit_log_entity`, `audit_log_entity_id`) and `audit_log_created_at`.

Rules the code keeps, checked by `tests/Feature/LAuditLogTest.php`:

- no password, token, or raw identity number is ever written. A failed sign-in leaves
  `audit_log_user_id` empty and stores a `sha256` HMAC of the identifier inside `changes`
- action names are dot-separated and stable: `auth.login_succeeded`, `auth.login_failed`,
  `auth.password_changed` today; `krs.submitted`, `krs.validated`, `grade.updated` when those
  modules land
- rows stay for at least one academic year, so nothing prunes the table

## Enumerations

33 enumerations exist, named after the ERD entity and column they belong to (`unit_level`,
`study_program_level`, `course_type`, `user_language`, `lecturer_status`, `class_parallel_code`,
`class_system`,
`grade_publish_status`, `bill_scheme`, …). Values are stored as short codes, not free text.

Implementation rule: a PostgreSQL `check` constraint or a lookup table, never a bare `string`
column with a comment. When a new enum value is needed, add a migration — do not widen the
column and hope.

## Migration rules

- One migration per pull request.
- File name carries the module prefix: `2026_12_01_0001_m03_create_krs_tables.php`.
- A merged migration is never edited. Corrections ship as a new migration.
- Expand before contract: add the new column, backfill, switch the code, and only then remove
  the old column — in separate pull requests.
- Staging and production hold different data. A migration that assumes an empty table will fail
  in production and pass locally. Write it to work on both.

## Where the full definition lives

The 48-table ERD with every column, type, key, and enum is maintained outside this repository in
the team's planning documents (ERD final, SRS section 8.3 column dictionary, section 8.4
enumerations). This file is a working summary; if the two disagree, the ERD wins and this file
gets fixed in the same pull request.
