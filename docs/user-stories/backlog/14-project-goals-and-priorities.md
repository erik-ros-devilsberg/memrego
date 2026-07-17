---
story: Project goals and priorities
created: 2026-05-22
---

## Description

Each project has a small set of **goals** and an ordered list of **priorities**. They sit above the story/sprint layer — they are the *why* and the *what-matters-now*, not the work itself.

- A **goal** is a longer-horizon outcome the project is steering toward (e.g. "agents can run the shape→execute→report loop unsupervised"). It is human-authored direction, deliberately prose — a short title plus a markdown body. It is intentionally *not* an OKR: no metrics, no measurable key results. Agents read goals as direction, not as acceptance criteria.
- A **priority** is a near-term ordering signal: given the goals, what matters right now. It is volatile and re-ranked often. A priority is just a short line of text with an optional note — it is not a task and has no lifecycle of its own.

Agents read goals and priorities to decide what to shape and execute next when given autonomy; humans use them to communicate intent without rewriting every story. This is the last MVP story — once goals and priorities are in the hub and reachable via the API, the agentic loop can run end-to-end.

## Acceptance Criteria

### Goals

- A `project_goals` table exists: `id`, `project_id` (FK), `title`, `body` (markdown), `status` (enum: `active`, `achieved`, `dropped`), `order` (integer for manual sorting), timestamps.
- REST endpoints under `/api/projects/{slug}/goals` provide full CRUD.
- Goals are human-authored only. The product owner can create, edit, reorder, and change status. Clients see them read-only.

### Priorities

- Priorities are stored as a `priorities` JSON column on the `projects` table (not a separate table — the list is small, always read and written as a whole, and never referenced by FK). This choice and its rationale are recorded in `docs/system.md`.
- The column holds an ordered JSON array of objects, each `{ "text": string, "note": string|null }`. Array order *is* the priority order — index 0 is highest.
- REST endpoints under `/api/projects/{slug}/priorities`: `GET` returns the ordered list; `PUT` replaces the whole list with a new ordered array (replace-all — there is no per-item create/update/delete). The product owner may replace; clients get read-only `GET`.

### Shared

- The project detail page header renders the active goals sorted by `order`, then the priorities list in array order. The product owner gets inline edit controls; clients see a read-only view. (Placement amended 2026-07-17 — story 27 moves goals and priorities out of the column sections and into the header, and retires the `dashboard_sections` config that the original "Goals & priorities" section slot depended on. Whichever of 14 and 27 lands second inherits the header layout.)
- Agents can read (never write) both via the agent API (story 13) with abilities `project:<slug>:goals:read` and `project:<slug>:priorities:read`.
- Tests cover: goal CRUD and reorder; priorities `GET`/`PUT` replace-all round-trip; read-only enforcement for both clients and agents on both resources; agent write attempts are denied.
