---
story: Sprint resource
created: 2026-05-22
---

## Description

A sprint is the shaped, ready-to-execute artifact derived from one or more user stories. The agile plugin already defines its shape (name, goal, acceptance criteria, tasks, risks/open questions, status, stories list). The hub mirrors that schema so an agent can shape a sprint locally and POST it back, OR fetch a sprint that was shaped in the hub.

Status lifecycle: `proposed` (agent has shaped, awaiting human approval), `approved` (human OK'd, agent may execute), `in_progress` (execution underway), `done`, `cancelled`.

## Acceptance Criteria

- A `sprints` table exists with at least: `id`, `project_id` (FK), `slug` (unique within project, kebab-case), `name`, `goal` (text), `acceptance_criteria` (json list of `{text, done}`), `tasks` (json list of `{text, done}`), `risks` (text, nullable), `status` (enum as above), `shaped_by` (user FK, may be an agent user), `approved_by` (user FK, nullable), `approved_at` (nullable), timestamps.
- A `sprint_story` pivot table links sprints to their user stories.
- Eloquent `Sprint` model with `project()`, `stories()`, `shapedBy()`, `approvedBy()` relations.
- A `SprintPolicy` mirroring the project policy. Additionally: only humans (non-agent role) can approve a sprint; agents cannot transition `proposed` → `approved`.
- REST endpoints under `/api/projects/{slug}/sprints`: index, show, store (agent shapes), update (limited fields once approved), approve (PATCH to `approved`), cancel.
- When a sprint moves to `approved`, the linked stories move to `in_sprint`. When the sprint moves to `done`, the stories move to `done`. When cancelled, stories revert to `backlog`.
- Tests cover: CRUD, the approval rule (agents blocked from approving), and the cascading status changes on linked stories.
