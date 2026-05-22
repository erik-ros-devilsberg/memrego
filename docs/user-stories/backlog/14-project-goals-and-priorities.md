---
story: Project goals and priorities
created: 2026-05-22
---

## Description

Each project has a small set of goals (longer-horizon outcomes) and priorities (the near-term ordering of what matters now). Agents read these to decide what to shape and execute next when given autonomy; humans use them to communicate intent without rewriting every story.

Keep it simple: a goal is a short title plus a markdown body; a priority is a tiny ordered list of strings. Both live under the project. This is the last MVP story — once goals and priorities are in the hub and reachable via the API, the agentic loop can run end-to-end.

## Acceptance Criteria

- A `project_goals` table exists: `id`, `project_id` (FK), `title`, `body` (markdown), `status` (enum: `active`, `achieved`, `dropped`), `order` (integer for manual sorting), timestamps.
- A `project_priorities` table exists OR (simpler) a `priorities` json column on `projects` holding an ordered list of `{text, note?}`. Pick the simpler option unless there's a reason; document the choice in `docs/system.md`.
- REST endpoints under `/api/projects/{slug}/goals` (full CRUD) and `/api/projects/{slug}/priorities` (read + replace-all-with-ordered-list).
- The project detail page (story 08) "Goals & priorities" section renders the active goals (sorted by `order`) and the priorities list in order. Admin/team can edit; clients see read-only.
- Agents can read goals and priorities via the agent API (story 13) with ability `project:<slug>:goals:read` / `priorities:read`. Agents cannot write — these are human-authored.
- Tests cover: CRUD for goals; reorder/replace for priorities; read-only enforcement for agents and clients.
