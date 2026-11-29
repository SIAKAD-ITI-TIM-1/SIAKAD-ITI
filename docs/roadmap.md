# Roadmap

Five weeks from 26 November 2026, six people, no feature deferred. The GitHub milestones
`Minggu 1` … `Minggu 5` carry the same dates and the issues that belong to each week. This file
is the human summary; the board is the working list.

| Week | Dates | Theme | Modules | What must work by Friday |
|---|---|---|---|---|
| 1 | 26 Nov – 2 Dec | Foundation | M01, M02, L | Repository and CI, schema and seeders, sign-in and sign-out, role check, response envelope, audit log, wireframes, frontend project running against a mock |
| 2 | 3 – 9 Dec | Academic core | M02, M03 | Master data writing, academic periods and KRS window, KRS fill and advisor validation, schedule without conflicts, KRS screens |
| 3 | 10 – 16 Dec | Results | M04, M05, M06 | Grade entry, IPS/IPK, KHS, transcript, progress, questionnaire gate, attendance |
| 4 | 17 – 23 Dec | Services | M07 – M13, M01 rest | Bills and invoices, letters with two-level approval, activities and SKPI, supporting activities, consultation, final project, yudisium, MBKM, suspension |
| 5 | 24 – 30 Dec | Information and closure | M14, M15, M16, L | Announcements, notifications, calendar, forum, help, per-role menu, printable documents, end-to-end testing, demo, handover |

## How the work is tracked

- One GitHub issue per user story, with its tasks as a checklist, its acceptance criteria, and
  the endpoints it owns. 51 issues, 94 tasks, 637 estimated hours.
- A milestone per week. An issue belongs to the week its first task must be finished.
- A task whose week was never decided is written as "week not decided by the PM" instead of
  being guessed.
- Problems, contradictions, and pending decisions are issues too, not side conversations.

## Known pressure points

1. Week 1 carries the most foundation work: schema, seeders, authentication, role check, and the
   mock server all at once. If something slips there, every later week slips with it.
2. The backend load is uneven. Roughly 140 hours sit on one person across five weeks; the
   rebalancing done on 29 November moved nine service tasks (63 hours) to the project manager
   and that is the current plan, not a suggestion to revisit weekly.
3. The form timeline submitted to the lecturer lists only the original 35 tasks. The board holds
   94. The difference is recorded as an issue rather than silently reconciled.
4. Mock first, integrate later: the frontend starts against `docs/openapi.yaml` from day one, so
   it never waits for a backend endpoint to be finished.

## Out of scope

No single sign-on integration with the campus identity provider, no real payment gateway, no
push notification provider, no campus-wide deployment. Each would add an external dependency the
team cannot test in five weeks; the application is built to accept them later without a schema
change.
