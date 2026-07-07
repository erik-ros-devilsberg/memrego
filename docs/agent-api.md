# Agent API contract

The surface that agent clients (DevilsbergOS and others) integrate against. It
is deliberately **separate** from the human dashboard API: personal access
tokens work **only** here under `/api/agent/*`, and the session-authenticated
dashboard cannot reach these routes. See `docs/system.md` for the auth split.

## Authentication

- **Bearer token.** Every request carries `Authorization: Bearer <token>`. The
  token is a Laravel Sanctum personal access token minted for a human owner with
  `php artisan agent:token <email> --name=<label> --ability=<ability>`. The agent
  acts *as that human*, bounded by the token's abilities.
- **No CSRF, no cookies.** Token auth is CSRF-immune; the `X-XSRF-TOKEN` flow is
  dashboard-only.
- Missing/invalid token → `401`. A session (cookie) request here → `403` (wrong
  mechanism).

## Abilities (scoping)

Access is driven entirely by token abilities — there is no membership policy on
this surface. Each ability names a project, a resource, and an action:

```
project:<project-slug>:<resource>:<action>
```

- `<resource>` ∈ `submissions`, `stories`, `sprints`
- `<action>` ∈ `read` (list/show), `write` (store/update/destroy)
- A token reaches **only** the endpoints its abilities name. A read-only token
  gets list/show; full CRUD needs the `:write` ability.
- The wildcard ability `*` satisfies every check.
- Missing the required ability, or a token scoped to a different project, → `403`.

Example: a token with `["project:devilsberg-os:stories:read",
"project:devilsberg-os:sprints:write"]` can list/read stories and fully manage
sprints on `devilsberg-os`, and nothing else.

## Conventions

- Base path: `/api/agent`.
- Successful reads/writes return `{ "data": ... }`. Creates return `201`,
  deletes return `204` with no body.
- Payloads are **lean** — no dashboard `can` permission blocks or `meta` hints.
- Project is bound by `{slug}`; stories and sprints bind by their own `slug`,
  submissions bind by numeric `id`.

---

## `GET /api/agent/whoami`

Identity probe. No ability required (any valid token).

```json
{
  "id": 7,
  "email": "erik.ros@devilsberg.com",
  "name": "Erik Ros",
  "is_admin": false,
  "auth": "token",
  "abilities": ["project:devilsberg-os:stories:read"]
}
```

---

## Submissions

The project intake queue. **Broader than the human surface**, which is
capture-only: here an agent can **triage** (change `status`) via `update` and
**hard-delete** via `destroy`. `index` is the whole project queue, not filtered
to the owning human. Statuses: `new`, `promoted`, `declined`.

| Method & path | Ability | Purpose |
|---|---|---|
| `GET /projects/{slug}/submissions` | `submissions:read` | List the whole queue |
| `GET /projects/{slug}/submissions/{id}` | `submissions:read` | Read one |
| `POST /projects/{slug}/submissions` | `submissions:write` | Create (status forced to `new`, owner = token's human) |
| `PUT\|PATCH /projects/{slug}/submissions/{id}` | `submissions:write` | Update / triage |
| `DELETE /projects/{slug}/submissions/{id}` | `submissions:write` | Hard delete |

Create:

```http
POST /api/agent/projects/devilsberg-os/submissions
{ "type": "bug", "title": "Login 500s on empty email", "body": "Steps: ..." }
```
```json
{ "data": { "id": 42, "project_id": 3, "user_id": 7, "type": "bug",
  "title": "Login 500s on empty email", "body": "Steps: ...", "status": "new" } }
```

Triage (promote/decline) via update:

```http
PATCH /api/agent/projects/devilsberg-os/submissions/42
{ "status": "promoted" }
```
```json
{ "data": { "id": 42, "status": "promoted", "...": "..." } }
```

`DELETE .../submissions/42` → `204` (no body).

---

## User stories

The project backlog. Full CRUD. `index` is blanket project-wide. `store` stamps
the token's human as `created_by` and defaults status to `backlog`. `update`
enforces the same status-transition rules as the dashboard (pass `reopen=true`
to move a `done` story backward). `destroy` is a **soft archive** — it sets
status `archived`, it does not delete the row.

| Method & path | Ability | Purpose |
|---|---|---|
| `GET /projects/{slug}/stories` | `stories:read` | List the backlog |
| `GET /projects/{slug}/stories/{story-slug}` | `stories:read` | Read one |
| `POST /projects/{slug}/stories` | `stories:write` | Create |
| `PUT\|PATCH /projects/{slug}/stories/{story-slug}` | `stories:write` | Update (guarded status transitions) |
| `DELETE /projects/{slug}/stories/{story-slug}` | `stories:write` | Archive (soft) |

Create:

```http
POST /api/agent/projects/devilsberg-os/stories
{ "slug": "agent-shaped-login", "title": "Harden login", "description": "..." }
```
```json
{ "data": { "id": 12, "slug": "agent-shaped-login", "title": "Harden login",
  "status": "backlog", "created_by": 7, "...": "..." } }
```

`DELETE .../stories/agent-shaped-login` archives it:

```json
{ "data": { "slug": "agent-shaped-login", "status": "archived", "...": "..." } }
```

---

## Sprints

Sprint plans, progress, and completion. Full CRUD. `store`/`update` accept a
`stories` array of story slugs (resolved against the project) and reuse the
dashboard's story-sync and cascading story-status behavior — e.g. moving a
sprint to `done` cascades its stories to `done`, `cancelled` returns them to
`backlog`. `store` stamps the token's human as `shaped_by`.

**Approval is human-only.** There is **no approve route** on this surface, and
the write requests **reject `status=approved`** (→ `422`). So a token can never
trigger the approval cascade — only a human at the dashboard can approve a
sprint. Assignable statuses here: `proposed`, `in_progress`, `done`,
`cancelled`.

| Method & path | Ability | Purpose |
|---|---|---|
| `GET /projects/{slug}/sprints` | `sprints:read` | List sprints (with story counts) |
| `GET /projects/{slug}/sprints/{sprint-slug}` | `sprints:read` | Read one (with linked stories) |
| `POST /projects/{slug}/sprints` | `sprints:write` | Create |
| `PUT\|PATCH /projects/{slug}/sprints/{sprint-slug}` | `sprints:write` | Update (rejects `approved`) |
| `DELETE /projects/{slug}/sprints/{sprint-slug}` | `sprints:write` | Delete |

Create:

```http
POST /api/agent/projects/devilsberg-os/sprints
{ "slug": "harden-login", "name": "Harden login", "goal": "Close the gaps",
  "stories": ["agent-shaped-login"] }
```
```json
{ "data": { "id": 5, "slug": "harden-login", "name": "Harden login",
  "status": "proposed", "shaped_by": 7, "stories": [ { "slug": "agent-shaped-login" } ] } }
```

Advance status (cascades to linked stories):

```http
PATCH /api/agent/projects/devilsberg-os/sprints/harden-login
{ "status": "done" }
```

Attempting to approve is rejected:

```http
PATCH /api/agent/projects/devilsberg-os/sprints/harden-login
{ "status": "approved" }
```
```json
{ "message": "The selected status is invalid.",
  "errors": { "status": ["The selected status is invalid."] } }
```

`DELETE .../sprints/harden-login` → `204` (no body).
