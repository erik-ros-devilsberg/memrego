---
story: Roles and permissions
created: 2026-05-22
---

## Description

The hub has four kinds of principals: admin, team member, client, and agent. They see different things. Admin (Erik) sees every project and every resource. Team members see whatever projects they are assigned to. Clients see only their own projects' surfaces. Agents are non-human; they authenticate via API tokens (see story 04) and operate on a scoped subset of one or more projects.

This story defines the role model, the project-membership pivot, and the authorization rules consumed by every later resource. Pick a well-known package (e.g. spatie/laravel-permission) rather than rolling our own unless there's a strong reason.

## Acceptance Criteria

- A `roles` concept exists with at minimum: `admin`, `team`, `client`, `agent`.
- A `project_user` (or equivalent) pivot table links users to projects, optionally with a per-project role.
- An admin sees all projects regardless of pivot membership. Non-admin users only see projects they're explicitly attached to.
- Authorization policies enforce the rules at the controller layer; a single canonical helper (gate, policy, or middleware) is used so later resources don't reinvent the rule.
- A seeder creates the four roles on `migrate --seed` so deployments don't require manual setup.
- Tests cover: admin sees everything; non-admin sees only their projects; non-admin cannot read or write projects they don't belong to (returns 403/404 as appropriate).
- The model and policy patterns established here are documented in `docs/system.md` so future resources follow them consistently.
