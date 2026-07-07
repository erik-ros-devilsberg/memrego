---
story: Agent API endpoints
created: 2026-05-22
---

> **Superseded and retired by story 22 (2026-07-07).** This story predates the
> agent-token rework and describes the agent surface on the *shared* human paths
> (`/api/projects/*`). Story 22 rebuilt that surface as a strictly separated,
> token-only `/api/agent/*` API. Every acceptance criterion here is delivered
> under that model: story fetch, sprint create, progress updates (via `update`),
> and completion (via `update` to `status=done`) are all covered by the agent
> stories/sprints CRUD; cross-project denial and the agent-cannot-approve rule
> are enforced; and the `docs/agent-api.md` contract exists. Paths and error
> bodies differ from this spec because the auth model changed. Retired to avoid a
> second, competing spec — see the *Agent API …* sections in `docs/system.md`.

## Description

The dedicated agent surface of the API: the endpoints DevilsbergOS (and future agents) call to pull work, push shaped sprints, update progress, and report completion. These largely reuse the resource controllers from stories 06, 09, and 11, but this story adds the few agent-specific endpoints and locks down ability requirements end-to-end.

The shape mirrors the agile plugin's flow so an agent built around that plugin can integrate with minimal glue code.

## Acceptance Criteria

- `GET /api/projects/{slug}/stories?status=backlog` — agent fetches its project's open stories. Requires ability `project:<slug>:stories:read`.
- `POST /api/projects/{slug}/sprints` — agent posts a shaped sprint (sprint payload matching the schema in story 11, plus the list of `story_slugs`). Server validates that all referenced stories exist and belong to the project. Status defaults to `proposed`. Requires ability `project:<slug>:sprints:write`.
- `PATCH /api/projects/{slug}/sprints/{sprintSlug}/progress` — agent updates `acceptance_criteria` checkboxes and `tasks` checkboxes on an in-progress sprint. Cannot change status to `approved` (humans only). Requires ability `project:<slug>:sprints:write`.
- `POST /api/projects/{slug}/sprints/{sprintSlug}/complete` — agent marks an approved sprint `done`, which cascades story status as defined in story 11. Requires ability `project:<slug>:sprints:write`.
- All endpoints honor the project-scoped Sanctum abilities from story 04 — a token for project A cannot touch project B.
- Endpoints return helpful 4xx errors with structured bodies (`{error, message, details?}`) so agents can react.
- Tests cover the happy path for each endpoint plus the cross-project access denial and the agent-cannot-approve rule.
- An `agent-api.md` file is added to `docs/` describing the endpoint set, ability names, and a minimal example request/response per endpoint — this is the contract DevilsbergOS will integrate against.
