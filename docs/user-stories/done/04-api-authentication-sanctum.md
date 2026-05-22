---
story: API authentication with Sanctum and per-project scopes
created: 2026-05-22
---

## Description

Agents (DevilsbergOS today, more in the future) authenticate to the hub's REST API using Laravel Sanctum personal access tokens. A token is bound to a specific agent user, scoped to one or more projects, and granted a set of abilities (e.g. `stories:read`, `sprints:write`, `status:report`). Tokens must be revocable from the admin UI later, but the underlying model and middleware are built here.

This story does not build any business endpoints yet — only the auth scaffolding plus a `/api/whoami` route that proves the chain works end-to-end.

## Acceptance Criteria

- Sanctum is installed and configured for API token authentication (not SPA cookie mode for agents).
- A token's abilities encode both action and project, e.g. `project:<slug>:stories:read`. The exact format is documented in `docs/system.md`.
- A reusable middleware (or gate) checks that a request's token has the required project-scoped ability and returns 403 otherwise.
- An `artisan` command can issue a token for a given agent user with a given list of abilities (used for now in lieu of UI).
- `GET /api/whoami` requires Sanctum auth and returns the authenticated user, their role, and the abilities on the presented token.
- Tokens belonging to a deleted or deactivated user no longer authenticate.
- Tests cover: valid token + matching ability succeeds; valid token + wrong project ability returns 403; expired/revoked token returns 401.
