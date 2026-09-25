# Agent API contract

The surface that agent clients (DevilsbergOS and others) integrate against. It
is deliberately **separate** from the human dashboard API: personal access
tokens work **only** here under `/api/agent/*`, and the session-authenticated
dashboard cannot reach these routes. See `docs/system.md` for the auth split.

## Authentication

- **Bearer token.** Every request carries `Authorization: Bearer <token>`. The
  token is a Laravel Sanctum personal access token minted for a human owner with
  `php artisan agent:token <email> --name=<label> --project=<slug>` (repeatable),
  or `--all` for every project the owner belongs to. The agent acts *as that
  human*.
- **No CSRF, no cookies.** Token auth is CSRF-immune; the `X-XSRF-TOKEN` flow is
  dashboard-only.
- Missing/invalid token → `401`. A session (cookie) request here → `403` (wrong
  mechanism).

## Scoping: project scope + the owner's live role

The token is **authentication plus a project scope** — it is never a privilege
grant. Two independent things must both hold for a request to succeed:

1. **The project is in the token's scope.** A token carries one `project:<slug>`
   entry per project its issuer selected — a subset of the projects that human
   belongs to. A request to a project outside that scope → `403`, even if the
   owner is a member. There is **no wildcard**: a token reaches exactly the
   projects it names.
2. **The owner's live role permits the action.** *What* the agent may do on an
   in-scope project is decided per request by the owner's current role, through
   the **same policies the human dashboard uses** — not by the token. An agent
   can never do what its owner's role could not, and role changes take effect
   immediately with no reissue (lose the role → the token loses the project).

Issuance is bounded to match: `agent:token` refuses a project the owner has no
role on (admins reach every project), refuses `*`, and requires at least one
project.

- A project the owner cannot view (not a member / role revoked) → `404` (don't
  leak existence), matching the dashboard's read-scoping.
- An in-scope, visible project where the role forbids the action → `403`.
- Human-only actions (e.g. sprint approval) **do not exist** on this surface —
  there is no such route to reach.

Example: a developer issued `["project:devilsberg-os"]` gets an agent that can
read and progress work on `devilsberg-os` — but cannot author the backlog or
create a sprint (the developer role can't), and cannot touch any other project.

## Conventions

- Base path: `/api/agent`.
- Successful reads/writes return `{ "data": ... }`. Creates return `201`,
  deletes return `204` with no body.
- Payloads are **lean** — no dashboard `can` permission blocks or `meta` hints.
- Project is bound by `{slug}`; stories and sprints bind by their own `slug`,
  submissions and tasks bind by numeric `id`.

---

## `GET /api/agent/whoami`

Identity probe. No project scope required (any valid token). `abilities` is the
token's project scope.

```json
{
  "id": 7,
  "email": "erik.ros@devilsberg.com",
  "name": "Erik Ros",
  "is_admin": false,
  "auth": "token",
  "abilities": ["project:devilsberg-os"]
}
```

---

## Submissions

The project intake queue. **Broader than the human surface**, which is
capture-only: here an agent can **triage** (change `status`) via `update` and
**hard-delete** via `destroy` — each still bounded by the owner's role. `index`
follows the dashboard scoping: a **product-owner** owner sees the whole queue,
any other role sees only submissions its owner filed. Statuses: `new`,
`promoted`, `declined`.

| Method & path | Owner role | Purpose |
|---|---|---|
| `GET /projects/{slug}/submissions` | any member (PO sees all, else own) | List the queue |
| `GET /projects/{slug}/submissions/{id}` | PO or the submitter | Read one |
| `POST /projects/{slug}/submissions` | any member | Create (status forced to `new`, owner = token's human) |
| `PUT\|PATCH /projects/{slug}/submissions/{id}` | PO (or author while `new`); `user_story_id` is PO-only | Update / triage / link |
| `DELETE /projects/{slug}/submissions/{id}` | product-owner | Hard delete |

Create:

```http
POST /api/agent/projects/devilsberg-os/submissions
{ "type": "bug", "title": "Login 500s on empty email", "body": "Steps: ..." }
```
```json
{ "data": { "id": 42, "project_id": 3, "user_id": 7, "type": "bug",
  "title": "Login 500s on empty email", "body": "Steps: ...", "status": "new",
  "user_story_id": null, "user_story": null } }
```

Triage (promote/decline) via update. `user_story_id` records the story that
covers the request; it may be sent with the status change, on its own, or as
`null` to clear the link. The story must be on the **same project** — anything
else is a `422` that does not say whether the story exists elsewhere.

```http
PATCH /api/agent/projects/devilsberg-os/submissions/42
{ "status": "promoted", "user_story_id": 17 }
```
```json
{ "data": { "id": 42, "status": "promoted", "user_story_id": 17,
  "user_story": { "slug": "12-dark-mode", "title": "Dark mode", "status": "in_sprint" },
  "...": "..." } }
```

Every submission payload carries the `user_story` block, `null` when unlinked.

Linking is a **product-owner** power and, unlike the rest of an update, it
survives triage: a promoted submission is otherwise read-only, but its covering
story stays correctable. Sending any other field on a triaged submission is
still `403`.

`DELETE .../submissions/42` → `204` (no body).

---

## User stories

The project backlog. Full CRUD. `index` is blanket project-wide. `store` stamps
the token's human as `created_by` and defaults status to `backlog`. `update`
enforces the same status-transition rules as the dashboard (pass `reopen=true`
to move a `done` story backward). `destroy` is a **soft archive** — it sets
status `archived`, it does not delete the row.

| Method & path | Owner role | Purpose |
|---|---|---|
| `GET /projects/{slug}/stories` | any member | List the backlog |
| `GET /projects/{slug}/stories/{story-slug}` | any member | Read one |
| `POST /projects/{slug}/stories` | product-owner | Create |
| `PUT\|PATCH /projects/{slug}/stories/{story-slug}` | product-owner | Update (guarded status transitions) |
| `DELETE /projects/{slug}/stories/{story-slug}` | product-owner | Archive (soft) |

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

| Method & path | Owner role | Purpose |
|---|---|---|
| `GET /projects/{slug}/sprints` | any member | List sprints (with story counts) |
| `GET /projects/{slug}/sprints/{sprint-slug}` | any member | Read one (with linked stories) |
| `POST /projects/{slug}/sprints` | product-owner | Create |
| `PUT\|PATCH /projects/{slug}/sprints/{sprint-slug}` | product-owner or developer | Update (rejects `approved`) |
| `DELETE /projects/{slug}/sprints/{sprint-slug}` | product-owner | Delete |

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

Sprints have **no `tasks` field** any more: a `tasks` array sent on create or
update is ignored, and responses don't include one. Tasks are their own
resource (below).

## Tasks

Tasks are how a sprint is worked in parallel. Each task has a `text`, a
`position` within its sprint, a `status`, and an optional `assignee`. An agent
acts as its human, so **"my tasks" means the tasks assigned to the token's
owner**. How a developer splits those between their own agents is up to them,
and `in_progress` is the signal that one of them has started a task.

**Status flow:** `open → in_progress → done`, and tasks may move back. Only an
**assigned** task can be `in_progress` (otherwise `422`). **Any change of
assignee resets the task to `open`**; re-assigning the same person is a no-op.

**Rules** (the owner's live role, the same as the dashboard):

| Action | Who |
|---|---|
| Read | any member |
| Create, edit text | product-owner, developer |
| Delete | product-owner |
| Change status | the task's assignee, or a product-owner |
| Assign anyone / reassign / unassign | product-owner |
| Claim an unassigned task (for themselves only) | developer |
| Hand over or release a task assigned to them | developer |

The assignee must be a **developer or product-owner of the project**
(otherwise `422` on `user_id`). When a member is removed from a project, or
demoted to stakeholder, their `open`/`in_progress` tasks there are unassigned
and reopened.

**Assignment is compare-and-set.** A change of assignee only lands if the task
is still held by whoever it was when the request read it. If another request
got there first (for example, two developers claiming the same task), the loser
gets **`409`** and the winner keeps the task. Reload the task and pick another.

| Method & path | Purpose |
|---|---|
| `GET /projects/{slug}/tasks` | All tasks on the project, ordered by sprint slug then position. Filters: `?assignee=me`, `?status=open,in_progress` (unknown status → `422`) |
| `GET /projects/{slug}/sprints/{sprint-slug}/tasks` | One sprint's tasks, in position order |
| `POST /projects/{slug}/sprints/{sprint-slug}/tasks` | Create `{ "text": "..." }`, appended at the end, `open`, unassigned |
| `PATCH /projects/{slug}/sprints/{sprint-slug}/tasks/{id}` | Edit `text` and/or change `status` |
| `PUT /projects/{slug}/sprints/{sprint-slug}/tasks/{id}/assignee` | Set, change or clear the assignee: `{ "user_id": 7 }` or `{ "user_id": null }` (`user_id` is required, even when null) |
| `DELETE /projects/{slug}/sprints/{sprint-slug}/tasks/{id}` | Delete → `204` |

A task id from another sprint or project → `404`.

Find work, claim it, start, finish:

```http
GET /api/agent/projects/devilsberg-os/tasks?assignee=me&status=open
```
```json
{ "data": [ { "id": 42, "sprint": "harden-login", "sprint_id": 5, "position": 1,
  "text": "Add rate limiting", "status": "open",
  "assignee": { "id": 7, "name": "Ada" } } ] }
```

```http
PUT /api/agent/projects/devilsberg-os/sprints/harden-login/tasks/43/assignee
{ "user_id": 7 }

PATCH /api/agent/projects/devilsberg-os/sprints/harden-login/tasks/42
{ "status": "in_progress" }

PATCH /api/agent/projects/devilsberg-os/sprints/harden-login/tasks/42
{ "status": "done" }
```

Hand a task to a colleague (it resets to `open` for them):

```http
PUT /api/agent/projects/devilsberg-os/sprints/harden-login/tasks/42/assignee
{ "user_id": 9 }
```

Two agents of the **same** human can still both claim and start the same `open`
task, because a repeat claim by the same person is a no-op, not a conflict.
Check `status` before starting, and treat `in_progress` as taken.
