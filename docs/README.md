# Documentation

Reference material for anyone reading or changing this repository — team members, reviewers, and
AI coding agents. Everything here is written in English, updated in the same pull request as the
code it describes, and kept short on purpose: a document nobody reads is worse than no document.

## What is in this folder

| File | Read it when you need | Contents |
|---|---|---|
| [`architecture.md`](architecture.md) | before writing your first controller or service | request flow, layers, module map M01–M16, authentication model, response envelope |
| [`schema.md`](schema.md) | before writing a migration or a model | 48 tables grouped by domain, column naming rules, migration rules |
| [`configuration.md`](configuration.md) | before adding a setting or starting locally | environment variables, test database setup, what must never be committed |
| [`deployment.md`](deployment.md) | before asking for a deploy, or when a deploy fails | staging and production layout, deploy steps, health checks, rollback |
| [`security.md`](security.md) | before touching authentication, roles, or error responses | session and token model, seven roles, twelve error types, secrets, how to report a hole |
| [`roadmap.md`](roadmap.md) | when you are unsure what comes next | five-week plan, module order, load pressure points, out-of-scope list |
| [`changelog.md`](changelog.md) | when you want to know what changed and when | version history in Keep a Changelog format |
| [`api-mock.md`](api-mock.md) | before building a page whose endpoint does not exist yet | how to serve the contract as a mock, with curl examples for success, 401, and 422 |
| [`openapi.yaml`](openapi.yaml) | when you build or consume an endpoint | API contract v1.6 — 73 paths, 93 operations, envelope, error types |

Two files sit outside this folder because tools look for them at the repository root:

- [`../AGENTS.md`](../AGENTS.md) — rules AI coding agents must follow (branching, migrations,
  secrets, what not to touch).
- [`../CLAUDE.md`](../CLAUDE.md) — project facts and commands, loaded automatically by Claude Code.

Team workflow rules — branch model, commit format, pull request size — are in
[`../CONTRIBUTING.md`](../CONTRIBUTING.md). Local setup and commands are in
[`../README.md`](../README.md).

## What is deliberately not here

The requirements specification, the ERD, the API contract document, and the product backlog stay
with the team's planning material. Copying them into this repository would create a second copy
that starts drifting the day it is committed, and the repository would carry hundreds of pages
that nobody edits while coding.

What lives here is the working summary: enough to write correct code without opening a 60-page
document, with a clear pointer to the authoritative source when the detail matters.

## Keeping this folder honest

- A change that alters behaviour updates the affected file here in the same pull request.
- A disagreement between this folder and the requirements documents is a bug — open an issue
  rather than picking one silently.
- If a file here grows past a few screens, it is time to split it or move detail into the
  authoritative document and keep a summary here.
