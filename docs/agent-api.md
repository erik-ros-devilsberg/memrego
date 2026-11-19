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
- **A single read embeds references, never bodies; a list embeds nothing.** An
  agent reads a sprint or a story many times per session and every byte lands
  in its context window, so a read names its related items in one line each
  (id or slug, title, status) and the item itself lives on its own resource,
  read only when its text is needed. Responses stay bounded as the project grows.
- Project is bound by `{slug}`; stories and sprints bind by their own `slug`,
  submissions and work packages bind by numeric `id`.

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

The project intake queue (requests: bugs and features). The agent surface
matches the human one, bounded by the owner's live role, plus one extra power:
**hard delete** (product owner). Every member's agent reads the whole queue,
as on the dashboard. Statuses: `new` (needs a decision), `promoted` (a
story covers it), `done` (that story is done), `declined` (we are not doing it).
`user_id` is the submitter; it is `null` once their account is deleted (the request stays).
Every request read carries `comment_count`. Members comment on requests in the dashboard, and the
product owner may leave instructions for agents there: read them with
`GET /projects/{slug}/submissions/{id}/comments` (newest first, `{ id, body, author: { id, name } | null,
created_at, edited }`). Agents only read comments; voting is human-only.

| Method & path | Owner role | Purpose |
|---|---|---|
| `GET /projects/{slug}/submissions` | any member | List the queue |
| `GET /projects/{slug}/submissions/{id}` | any member | Read one |
| `POST /projects/{slug}/submissions` | any member | Create (status forced to `new`, owner = token's human) |
| `PUT\|PATCH /projects/{slug}/submissions/{id}` | PO or the submitter | Edit content (`type`, `title`, `body`) |
| `PUT /projects/{slug}/submissions/{id}/story` | product-owner | Attach the covering story (promotes) |
| `DELETE /projects/{slug}/submissions/{id}/story` | product-owner | Detach it (back to `new`) |
| `POST /projects/{slug}/submissions/{id}/decline` | product-owner | Decline, with an optional `reason` |
| `POST /projects/{slug}/submissions/{id}/reopen` | product-owner | Back to `new`; clears the reason |
| `GET /projects/{slug}/submissions/{id}/comments` | any member | Its comments, newest first (read only) |
| `DELETE /projects/{slug}/submissions/{id}` | product-owner | Hard delete (its images too) |
| `POST /projects/{slug}/submissions/{id}/images` | PO or the submitter | Add an image (multipart field `image`) |
| `GET /projects/{slug}/submissions/{id}/images/{image}` | any member | The image file (WebP) |
| `DELETE /projects/{slug}/submissions/{id}/images/{image}` | PO or the submitter | Remove an image |

**Images.** Every submission payload carries `images: [{id, url, width, height, size}]`,
oldest first. `url` is the image's agent endpoint, a stable link: fetch it with the
token (`hub submissions images get <id> <image> <file>` saves it). An upload is a JPEG, PNG, GIF or WebP file of
at most 3 MB (422 otherwise, also for a file that cannot be read as an image). The
hub stores it as WebP, at most 1920px on its longest side and at most 1 MB. The
reply is the submission, with status 201.

**Filters.** `?status=` (one status, or `active` for `new` + `promoted`),
`?type=` and `?q=` (title or body, case-insensitive) narrow the list.

**Paging is opt-in.** Without `page` the whole list comes back as `{ "data": [...] }`.
Send `?page=N` (and `per_page`, 1 to 100, default 20) for one page plus
`meta: { current_page, last_page, per_page, total }`.

Create:

```http
POST /api/agent/projects/devilsberg-os/submissions
{ "type": "bug", "title": "Login 500s on empty email", "body": "Steps: ..." }
```
```json
{ "data": { "id": 42, "project_id": 3, "user_id": 7, "type": "bug",
  "title": "Login 500s on empty email", "body": "Steps: ...", "status": "new",
  "decline_reason": null, "user_story_id": null, "user_story": null, "images": [] } }
```

Triage has its own endpoints, because the status follows the covering story:
attaching promotes (or makes it `done` if the story is done), detaching returns
it to `new`. `PATCH` refuses `status` and `user_story_id` (422). The story must
be on the **same project**; anything else is a `422` that does not say whether
the story exists elsewhere.

```http
PUT /api/agent/projects/devilsberg-os/submissions/42/story
{ "user_story_id": 17 }
```
```json
{ "data": { "id": 42, "status": "promoted", "user_story_id": 17,
  "user_story": { "slug": "12-dark-mode", "title": "Dark mode", "status": "in_sprint" },
  "...": "..." } }
```

Decline and reopen only work while no story is attached (422; detach first). A
decline may carry a `reason` (at most 1000 characters) that the requester sees;
reopening or attaching a story clears it.

```http
POST /api/agent/projects/devilsberg-os/submissions/42/decline
{ "reason": "Covered by the sprint page rework" }
```

Every submission payload carries the `user_story` block (`null` when unlinked)
and `decline_reason`.

`DELETE .../submissions/42` → `204` (no body).

**No move.** A request filed in the wrong project is moved to the right one by
its submitter or a product owner in the dashboard; there is no agent route for
it, and the hub CLI cannot move one.

---

## User stories

The project backlog. Full CRUD. `index` is blanket project-wide. `store` stamps
the token's human as `created_by` and defaults status to `backlog`. `update`
enforces the same status-transition rules as the dashboard (pass `reopen=true`
to move a `done` story backward). **`done` can't be set here** (→ `422`): a story
is done when the product owner accepts it in the dashboard. When a story's work
is finished, leave it `in_sprint` and say so. `destroy` is a **soft archive** — it sets
status `archived`, it does not delete the row. `acceptance_criteria` is an ordered list of
strings (at most 500 characters each; `[]` or `null` clears it); the product owner ticks them one by
one when accepting. Text is still accepted and split one line per item.

| Method & path | Owner role | Purpose |
|---|---|---|
| `GET /projects/{slug}/stories` | any member | List the backlog; `?status=` (a status, or `active` = backlog, shaping, in sprint) and `?q=` (title, slug or description) narrow it |
| `GET /projects/{slug}/stories/{story-slug}` | any member | Read one, with `sprint` (`{ slug, status }`: the open sprint it is in, else the latest; `null` in the backlog, and for a stakeholder) and `submissions` (the requests attached to it, `{ id, type, title, status }` each; `[]` when none). The list carries neither |
| `POST /projects/{slug}/stories` | product-owner | Create |
| `PUT\|PATCH /projects/{slug}/stories/{story-slug}` | product-owner | Update (guarded status transitions) |
| `DELETE /projects/{slug}/stories/{story-slug}` | product-owner | Archive (soft) |

Create:

```http
POST /api/agent/projects/devilsberg-os/stories
{ "slug": "agent-shaped-login", "title": "Harden login", "description": "...",
  "acceptance_criteria": ["Five failed sign-ins lock the account", "The lock is logged"] }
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

A sprint is a **timebox** (a start and an end date, usually a week) with a goal,
holding several stories. Full CRUD. `store`/`update` accept a `stories` array of
story slugs (resolved against the project) and reuse the dashboard's story-sync
and cascading story-status behavior: a story added to a proposed sprint becomes
`shaping`, to a started one `in_sprint`, and one taken out goes back to `backlog`;
approving a sprint moves its stories to `in_sprint`, `cancelled` returns them to
`backlog`. `store` stamps the token's human as `shaped_by`.

**Dates:** `start_date` and `end_date` (`YYYY-MM-DD`) are **required on create**,
and the end may not be before the start (→ `422`). An update may send one of them;
it is checked against the other. A date can be changed but not cleared.

**Approving and closing are human-only.** There is **no approve or close route**
on this surface, and the write requests **reject `status=approved` and
`status=done`** (→ `422`). The product owner approves a sprint at planning,
accepts each finished story, and closes the sprint in the dashboard (deciding
where each unfinished story goes; nothing carries over automatically). Assignable
statuses here: `proposed`, `in_progress`, `review`, `cancelled`, along the moves
the sprint allows (otherwise `422` on `status`): `in_progress` to `review`, `review`
back to `in_progress`, any proposed or started sprint to `cancelled`, and a
cancelled one back to `proposed` (a human approves it again). Nothing leaves `done`. `review` is how an agent says the sprint's work is
finished. Cancelling needs a product owner (a developer gets `403`).

| Method & path | Owner role | Purpose |
|---|---|---|
| `GET /projects/{slug}/sprints` | any member | List sprints (with story counts) |
| `GET /projects/{slug}/sprints/{sprint-slug}` | any member | Read one, with its stories, its `work_packages` as references (`{ id, title, status, assignee_id, story }` each, in position order; `story` is the slug or `null`) and the project's `definition_of_done`. The list carries no work packages |
| `POST /projects/{slug}/sprints` | product-owner | Create |
| `PUT\|PATCH /projects/{slug}/sprints/{sprint-slug}` | product-owner or developer | Update (rejects `approved` and `done`) |
| `DELETE /projects/{slug}/sprints/{sprint-slug}` | product-owner | Delete; its open stories go back to the backlog and its work packages are deleted |

Create:

```http
POST /api/agent/projects/devilsberg-os/sprints
{ "slug": "week-40", "name": "Week 40", "goal": "Close the login gaps",
  "start_date": "2026-09-28", "end_date": "2026-10-02",
  "stories": ["agent-shaped-login"] }
```
```json
{ "data": { "id": 5, "slug": "week-40", "name": "Week 40", "status": "proposed",
  "start_date": "2026-09-28", "end_date": "2026-10-02", "shaped_by": 7,
  "stories": [ { "slug": "agent-shaped-login" } ] } }
```

Say the work is finished:

```http
PATCH /api/agent/projects/devilsberg-os/sprints/week-40
{ "status": "review" }
```

Attempting to approve (or close, with `done`) is rejected:

```http
PATCH /api/agent/projects/devilsberg-os/sprints/week-40
{ "status": "approved" }
```
```json
{ "message": "The selected status is invalid.",
  "errors": { "status": ["The selected status is invalid."] } }
```

`DELETE .../sprints/week-40` → `204` (no body).

Sprints have **no `tasks` field**: a `tasks` array sent on create or update is
ignored, and responses don't include one. The work lives in work packages (below).

## Work packages

Work packages are how a sprint is worked in parallel. The developers (humans or
agents) create them at sprint planning, splitting the sprint's stories, and may
add or split them during the sprint; there is no approval step. Each has a
`title`, an optional markdown `description`, a `checklist` (an ordered list of
`{ "text": "...", "done": false }`), an optional `module` (one of the project's
module tags), a `position` within its sprint, a `status`, an optional `assignee`,
an optional `story` (the sprint story it delivers) and a `comment_count`. An agent acts as its human, so
**"my work packages" means the ones assigned to the token's owner**. How a
developer splits those between their own agents is up to them, and `in_progress`
is the signal that one of them has started.

**Story link:** send `story` (a story slug) on create or update, or `null` to
clear it. It must be a story **of the same sprint** (otherwise `422` on `story`).
Finishing work packages doesn't finish the story: the product owner accepts it.

**Details:** `title` is required on create (older clients may still send it as
`text`). `description` and `module` take `null` to clear; `checklist` replaces the
whole list (`[]` clears it; at most 100 items of at most 500 characters). `module`
must be one of the project's module tags (otherwise `422`).

**Status flow:** `open → in_progress → done`, and they may move back. Only an
**assigned** work package can be `in_progress` (otherwise `422`). **Work is taken
only from a running sprint** (`in_progress`): claiming, assigning someone and
starting are refused in a proposed, review, done or cancelled sprint (`422` on
`user_id` or `status`), for everyone. Releasing and marking done stay open. **A done work
package names who did it**: marking an unassigned one `done` needs `assignee_id` in
the same `PATCH` (judged like an assignment: a developer names only themselves;
otherwise `422` on `assignee_id`). **Any change of assignee resets it to `open`**,
except on a done work package: nobody claims, hands over or releases one (`422` on
`user_id`), and only a product-owner corrects its assignee, which leaves it `done`.
Re-assigning the same person is a no-op.

**Rules** (the owner's live role, the same as the dashboard):

| Action | Who |
|---|---|
| Read | any member |
| Create, edit details or story link | product-owner, developer |
| Delete | product-owner |
| Change status | the work package's assignee, or a product-owner |
| Assign anyone / reassign / unassign | product-owner |
| Correct who did a done one | product-owner |
| Read comments | any member who sees sprints |
| Add a comment | product-owner, developer |
| Read module tags | any member |
| Set module tags | product-owner |
| Read the Definition of Done | any member |
| Set the Definition of Done | product-owner, developer |
| Claim an unassigned one (for themselves only) | developer |
| Hand over or release one assigned to them | developer |

The assignee must be a **developer or product-owner of the project**, for an
admin too (otherwise `422` on `user_id`). When a member is removed from a
project, or demoted to stakeholder, their `open`/`in_progress` work packages there
are unassigned and reopened. When their account is deleted, that happens on every project, and their done
work packages lose the assignee (`null`) but stay done.

**Assignment is compare-and-set.** A change of assignee only lands if the work
package is still held by whoever it was when the request read it. If another
request got there first (for example, two developers claiming the same one), the
loser gets **`409`** and the winner keeps it. Reload and pick another.

| Method & path | Purpose |
|---|---|
| `GET /projects/{slug}/work-packages` | All work packages on the project, ordered by sprint slug then position. Filters: `?assignee=me`, `?status=open,in_progress` (unknown status → `422`) |
| `GET /projects/{slug}/sprints/{sprint-slug}/work-packages` | One sprint's work packages, in position order |
| `GET /projects/{slug}/sprints/{sprint-slug}/work-packages/{id}` | One work package in full: `description`, `checklist`, `comment_count`; the sprint read carries only a reference to it. A work package of another sprint is `404` |
| `POST /projects/{slug}/sprints/{sprint-slug}/work-packages` | Create `{ "title": "...", "description": "...", "checklist": [...], "module": "api", "story": "slug" }` (all but `title` optional), appended at the end, `open`, unassigned |
| `PATCH /projects/{slug}/sprints/{sprint-slug}/work-packages/{id}` | Edit the details, change `story` and/or `status` (with `assignee_id` when marking an unassigned one `done`) |
| `PUT /projects/{slug}/sprints/{sprint-slug}/work-packages/{id}/assignee` | Set, change or clear the assignee: `{ "user_id": 7 }` or `{ "user_id": null }` (`user_id` is required, even when null) |
| `DELETE /projects/{slug}/sprints/{sprint-slug}/work-packages/{id}` | Delete → `204` |
| `GET /projects/{slug}/sprints/{sprint-slug}/work-packages/{id}/comments` | The comments, oldest first: `{ id, body, author: { id, name } \| null, created_at }` |
| `POST /projects/{slug}/sprints/{sprint-slug}/work-packages/{id}/comments` | Add `{ "body": "..." }` (plain text, at most 2000 characters) → `201` |
| `GET /projects/{slug}/module-tags` | The project's module tags: `{ "data": ["api", "ui"] }` |
| `PUT /projects/{slug}/module-tags` | Replace them: `{ "items": ["api", "ui"] }` (distinct, at most 100 characters each; `[]` clears) |
| `GET /projects/{slug}/definition-of-done` | The project's Definition of Done: `{ "data": ["Tests pass"] }` |
| `PUT /projects/{slug}/definition-of-done` | Replace it: `{ "items": ["Tests pass"] }` (at most 500 characters each; `[]` clears); the whole team owns it |

A work package id from another sprint or project → `404`.

Find work, claim it, start, finish:

```http
GET /api/agent/projects/devilsberg-os/work-packages?assignee=me&status=open
```
```json
{ "data": [ { "id": 42, "sprint": "week-40", "sprint_id": 5, "position": 1,
  "title": "Add rate limiting", "description": null, "checklist": [], "module": "api",
  "comment_count": 0, "status": "open", "story": "agent-shaped-login",
  "assignee": { "id": 7, "name": "Ada" } } ] }
```

```http
PUT /api/agent/projects/devilsberg-os/sprints/week-40/work-packages/43/assignee
{ "user_id": 7 }

PATCH /api/agent/projects/devilsberg-os/sprints/week-40/work-packages/42
{ "status": "in_progress" }

PATCH /api/agent/projects/devilsberg-os/sprints/week-40/work-packages/42
{ "status": "done" }
```

Hand one to a colleague (it resets to `open` for them):

```http
PUT /api/agent/projects/devilsberg-os/sprints/week-40/work-packages/42/assignee
{ "user_id": 9 }
```

Two agents of the **same** human can still both claim and start the same `open`
work package, because a repeat claim by the same person is a no-op, not a
conflict. Check `status` before starting, and treat `in_progress` as taken.
