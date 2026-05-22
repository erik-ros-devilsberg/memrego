---
story: Project resource
created: 2026-05-22
---

## Description

The Project is the central organizing entity of the hub. Every user story, sprint, goal, and agent token attaches to a project. The MVP must support these projects out of the gate: devilsberg.com (freelance practice), Kopplr Werkt, 1m.news, CREW-CRAFT, the open-source repos, plus DevilsbergOS and any other agentic repos.

Projects need some shared fields and room for per-project customization, because dashboards may need slightly different layouts per project. Store customization in a JSON column rather than over-modeling up front.

## Acceptance Criteria

- A `projects` table exists with at least: `id`, `slug` (unique, kebab-case), `name`, `description` (text), `kind` (enum: `brand`, `oss`, `agentic`, `internal`), `status` (enum: `active`, `paused`, `archived`), `repo_url` (nullable), `config` (json, default `{}`), timestamps.
- An Eloquent `Project` model exposes those fields and a `users()` relation via the pivot from story 03.
- A `ProjectPolicy` enforces: admin can do anything; team/client can view projects they're attached to and update only fields permitted by their role.
- REST endpoints: `GET /api/projects` (scoped to caller's visible projects), `GET /api/projects/{slug}`, `POST /api/projects` (admin only), `PATCH /api/projects/{slug}`, `DELETE /api/projects/{slug}` (admin only, soft-deletes by setting status to archived).
- A seeder creates the initial set of projects (devilsberg freelance, Kopplr Werkt, 1m.news, CREW-CRAFT, DevilsbergOS, db-content-machine, dcree, sollicitatie-machine) with sensible defaults.
- Tests cover: admin can CRUD; non-admin can list/read only attached projects; archive does not hard-delete.
