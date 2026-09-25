# Central Planning — Devilsberg Hub

This is the backend hub for all Devilsberg activities. It is the source of truth for project goals, user stories, sprints, and status. Agentic repos (DevilsbergOS and others) pull work from here, push results back, and humans supervise on the edge.

## What lives here

- **Project registry** — every Devilsberg project (freelance practice, Kopplr Werkt, 1m.news, CREW-CRAFT, open source repos, etc.) with goals, priorities, status.
- **User stories and sprints** — authored here, shaped by agents, executed by agents in their respective repos, reported back here.
- **Dashboards** — overview across all projects plus per-project drill-down.
- **API** — authenticated REST surface for agents to fetch work and push results.

## What does NOT live here

- The public devilsberg.com marketing site (homepage, blog, contact form). That stays in `../devilsberg.com` as a static Vite build.
- Agent execution logic. That lives in each agentic repo (e.g. DevilsbergOS). The hub only stores their inputs and outputs.

## Tech stack

- **Laravel** (latest stable) + **MariaDB**. No Redis — use the database driver for queue/cache if ever needed.
- **Dashboard**: standalone client-side **Vue SPA**, no SSR. currently lives in this repo, will be exported to its own repo. 
- **CSS**: no Tailwind. Central CSS for a consistent look-and-feel, built on the existing BEM CSS in `../devilsberg.com/src/css/`. Adapt and extend rather than fork-and-forget.
  - **Keep CSS lean. Reuse shared classes; do not mint a bespoke class per component.** All card/panel surfaces on the dashboard use the single shared `.card` class — no `.project-card`, `.submission-row`-as-panel, etc. Add a modifier only when a real visual variant is needed. Prefer extending an existing rule over adding a new block.
- **Hosting**: Laravel Forge on a VPS.

## Auth model

- **Humans**: email/password with 2FA (TOTP). Dashboard SPA uses **Sanctum SPA cookie/session auth** — SPA and API are sibling subdomains, session cookie scoped to `.devilsberg.com`, httpOnly so XSS can't read it.
  - **CSRF**: cookie auth means writes need CSRF. SPA calls `GET /sanctum/csrf-cookie`, then echoes the `XSRF-TOKEN` cookie as the `X-XSRF-TOKEN` header. Read it inline — **no cookie library**. Not needed until the first write endpoint (GETs carry no CSRF).
  - **Config**: `SANCTUM_STATEFUL_DOMAINS`=SPA subdomain; `SESSION_DOMAIN=.devilsberg.com`; `SESSION_SAME_SITE=lax`; `cors.php` `supports_credentials=true`; SPA fetch uses `credentials: 'include'`.
- **Agents**: an agent is **not an account**. It is a scoped Laravel Sanctum personal access token that a human user issues (via `agent:token`) and drops into the agent repo's local config. The agent acts *as that human*, bounded by the token's per-project abilities. Token auth is CSRF-immune; the CSRF flow above is dashboard-only. A request carrying such a token is treated as an agent — e.g. it cannot approve a sprint (only a human at the dashboard can).
- **Roles**: admin (system superuser), product-owner (owns backlog for their projects), developer (executes work, no backlog ownership), stakeholder (their projects only, submits requests). Roles are per-project pivot roles on human users; "agent" is a token-auth mechanism, not a role.
- Everything is behind auth. There are no public dashboards.

## Relationship to other repos

- `../DevilsbergOS` — first agentic client of the hub. Pulls assigned stories, shapes sprints, executes, pushes status back.
- `../db-content-machine`, `../dcree`, `../sollicitatie-machine`, etc. — registered as projects in the hub; integrate with the API as they mature.
- `../devilsberg.com` — separate public site, not coupled to this hub.

## Local dev environment

Prereqs: PHP 8.3+, Composer, Node/npm, and a running MariaDB with the `central_planning` database/user (see `DB_*` in `.env`).

First-time setup (fresh clone):

```
composer install                 # backend deps
npm install                      # frontend deps
cp .env.example .env             # then set DB_* and run key:generate
php artisan key:generate
php artisan migrate               # or migrate:fresh for a clean slate
php artisan make:admin <email>    # create a login (public registration is disabled)
```

Day-to-day startup (both servers at once):

```
composer dev
```

`composer dev` runs the Laravel server, queue listener, log tailer (pail), and Vite concurrently, killing all if one dies. The web server binds to **port 8050** (set via `SERVER_PORT` in `.env`). App: <http://127.0.0.1:8050>, dashboard SPA at `/dashboard`.

## Commands

- `composer dev` — start server + queue + logs + Vite together (server on <http://127.0.0.1:8050>)
- `php artisan serve` — run just the Laravel dev server (port 8050 via `SERVER_PORT`)
- `npm run dev` — run the Vite dev server for frontend assets
- `php artisan migrate` — apply database migrations against the configured connection
- `php artisan migrate:fresh` — drop everything and re-run all migrations (local only)
- `php artisan test` — run the PHPUnit suite (runs against the MariaDB `central_planning_test` database, see `phpunit.xml`)
- `npm run test:vue` — run the Vitest component suite (jsdom, see `vitest.config.js`)
- `python3 -m unittest discover plugins/hub/tests` — run the hub CLI's Python tests (stdlib, no network)
- `php artisan tinker` — interactive REPL against the app
- `composer install` / `npm install` — install backend / frontend deps
- `php artisan make:admin <email>` — create an admin user (CLI-only, public registration is disabled)
- `php artisan agent:token <email> --name=<label> --ability=<ability>` — issue a scoped Sanctum token to a human user for an agent to use (agents are tokens, not accounts; there is no `make:agent`)

## Code Style

- PSR-4 autoloading. Format with **Pint** (`vendor/bin/pint`) — it is the source of truth for whitespace.
- Indentation: 4 spaces (2 spaces for YAML), per `.editorconfig`.
- Classes PascalCase (`SprintController`); methods/variables camelCase (`store()`, `$validatedData`); DB columns snake_case (`project_id`).
- Group imports by type (models, requests, resources).
- Controllers: authorize with policies and return explicit HTTP status codes; error responses via `response()->json()` with an explicit status.
- Models: declare `$fillable`; name relationship methods to match the relation.
- **Destructive actions need confirmation.** Any UI action that revokes, removes, or deletes must route through the shared `ConfirmDialog.vue` before it fires — never call the destroy endpoint straight from the button. Never use the browser's native `confirm()`.
- **Never use emojis** in code, comments, or commit messages.

## Testing Standards

- **Method names**: `test_` prefix describing the scenario (e.g. `test_only_product_owner_can_write`).
- **Routes**: use the `route()` helper with route names, never hardcoded URLs — `route('sprints.index')`, `route('sprints.destroy', $sprint)`.
- **Auth**: use `Sanctum::actingAs()` for authenticated requests.
- **Organization**: split tests by controller action (Index / Store / Update / Destroy).
- **Access rights**: test both authenticated and unauthenticated access; for policies, test each role's reach.
- **Assertions**: use specific ones — `assertOk()`, `assertCreated()`, `assertUnauthorized()`, `assertForbidden()`.
- **Do not run the full suite** with a bare `php artisan test` — it is resource intensive and times out. Run specific files or filter: `php artisan test tests/Feature/SprintTest.php --filter=test_name`.

## Dogfooding: the hub is the backlog

This project is developed **through the hub itself**. The hub (running locally via `composer dev`) holds
this project's requests and stories; the `plugins/hub` CLI is how agents read and write them.

**This is experimental.** The goal is to learn how working through the hub feels before other projects
rely on it. Expect the CLI, the config and this workflow to change; when something is awkward or
breaks, say so — that feedback is the point, and it becomes a request or story in the hub.

- **CLI**: `python3 plugins/hub/bin/hub <resource> <action> [options]` (`--help` at every level).
  Resources: `whoami`, `submissions` (= requests), `stories`, `sprints`, `tasks`.
- **Skills**: the `hub` plugin (this repo is its marketplace) adds `hub:setup`, `hub:requests`,
  `hub:backlog` and `hub:work`. Prefer them when installed; they wrap the same CLI.
- **Config** is in this repo's `.env`: `AGILE_AGENTIC_API_URL`, `AGILE_AGENTIC_ACCESS_TOKEN`,
  `AGILE_AGENTIC_PROJECT`. Never print or read out the token.
- **"Requests" means hub submissions.** When asked about requests, list them from the hub
  (`hub submissions list`), not from files.
- **New stories go into the hub.** Create them with `hub stories create` without asking — that is the
  point. Link the request a story answers with `hub submissions update <id> --story-id <story id>`.
  Also write the local file in `docs/user-stories/backlog/`, because the agile plugin below still
  reads files; keep both copies in step until the agile flow moves into the hub.
- Writing through the hub API is normal use and is allowed. The dev-database ban covers migrations
  and artisan DB commands, not API calls.
- **Plugins, not to be confused:** `agile` (in `../private-claude-plugins`) is the file-based workflow
  below, in production across projects — do not change it. `agl` (same repo) is an earlier,
  unfinished API client — ignore it. `hub` (`plugins/hub` here) is the new API client this project uses.

## Agile Workflow

This project uses the agile plugin. Follow these rules when building features.

### Flow

```
1. Human writes user stories to docs/user-stories/backlog/
2. /agile:shape <story-slug> [<story-slug2> ...]
        → product-manager reads stories and shapes a sprint plan → saved to docs/sprints/
        STOP: human reviews and approves plan
3. /agile:execute docs/sprints/<sprint-slug>.md
        → developer implements (TDD: tests first, then implement)
        STOP: human reviews the work
4. /agile:review (optional, ad-hoc)
        → reviewer reports findings inline
        → human fixes defects now or creates new user stories
5. /agile:wrap-sprint
        → documents sprint in docs/system.md
        → moves user stories to docs/user-stories/done/
        → deletes sprint plan
6. /agile:commit → commit and push
```

### Rules

- Never start building without an approved sprint plan in `docs/sprints/`
- Sprint plans are the single source of truth for the sprint — update them as execution progresses
- Developer writes tests first (red phase), then implements (green phase) — never skip the red phase
- Review is optional and ad-hoc — trigger it with `/agile:review` when you want it
- Defects found in review are either fixed immediately or become new user stories

### Directory structure

- `docs/user-stories/backlog/` — pending user stories (human-written)
- `docs/user-stories/done/` — completed user stories (moved here by `/agile:wrap-sprint`)
- `docs/sprints/` — active sprint plans (deleted after `/agile:wrap-sprint`)
- `docs/system.md` — the current-state system reference, organised by topic

**Keep `docs/system.md` tight.** It is a reference to what the system *is now*, not a
changelog. `/agile:wrap-sprint` must edit the relevant topic section in place — never append
a per-sprint entry. When a sprint reverses an earlier decision, rewrite that section to the
new truth and delete the superseded prose; drop blow-by-blow narration and "considered and
rejected" asides. Record only how things work now plus non-obvious decisions and gotchas.

### User story format

File naming: `NN-story-name.md` — use a two-digit number prefix to control ordering (e.g. `01-user-authentication.md`, `02-password-reset.md`).

```markdown
---
story: <Story Name>
created: YYYY-MM-DD
---

## Description

<What needs to be built and why>

## Acceptance Criteria

- <criterion 1 — specific and testable>
- <criterion 2>
```

### Human gates

1. After `/agile:shape` — approve the sprint plan before executing
2. After `/agile:execute` — review the work and decide whether to run `/agile:review`
