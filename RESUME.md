# Resume

This file describes the in-flight state of the central-planning hub so the next
Claude session can pick up cleanly. Update it whenever you stop mid-flow.

## Active goal

`/goal shape and implement each user story one by one. wrap sprints and commit between sprints. use the agile plugin.`

The stop hook re-asserts this every turn. Keep cycling through `docs/user-stories/backlog/` in order.

## Where we are right now (2026-05-22)

Sprint 5 (`vue-dashboard-shell`) finished execution but is **not yet wrapped or committed**.

- Code shipped, 54 tests pass (`php artisan test`), `npm run build` succeeds.
- `docs/sprints/vue-dashboard-shell.md` status is `done`, all task boxes checked.
- `docs/status.md` row shows `done`.
- **Still to do for this sprint**: append a "Dashboard SPA" section to `docs/system.md`, `mv docs/user-stories/backlog/05-vue-dashboard-shell.md docs/user-stories/done/`, `rm docs/sprints/vue-dashboard-shell.md`, then run
  `/home/erik/git/devilsberg-code/private-claude-plugins/agile/skills/commit/commit.sh "Vue 3 dashboard SPA shell with central BEM CSS"`.

Next user story after wrap: `07-projects-overview-dashboard`.

## Completed sprints (committed locally)

Reverse chronological. Push has been failing because **no git remote is configured** — every sprint is committed locally and the push step warns.

1. Laravel bootstrap — `laravel-bootstrap`
2. Human auth with TOTP 2FA via Fortify — `human-auth-totp-2fa`
3. Projects + roles + ProjectPolicy + REST API — `projects-with-roles-and-policy` (covered stories 06 + 03 together)
4. Sanctum agent API auth + `EnsureTokenAbility` middleware — `agent-api-auth-with-sanctum`
5. Vue dashboard shell — `vue-dashboard-shell` (not yet wrapped/committed)

Authoritative system documentation lives in `docs/system.md` — read it before designing.

## Remaining backlog (in original order)

The user re-ordered once already (projects first → 06 done before 03). Be open to re-ordering again if a story has unmet dependencies.

- `07-projects-overview-dashboard.md`
- `08-project-detail-page.md`
- `09-user-story-resource.md`
- `10-user-story-management-ui.md`
- `11-sprint-resource.md`
- `12-sprint-shaping-and-approval-ui.md`
- `13-agent-api-endpoints.md`
- `14-project-goals-and-priorities.md`

## Per-cycle workflow

Per `CLAUDE.md`:

1. `/agile:shape <story-slug>` — review the user story, ask clarifying questions only if genuinely ambiguous, write the plan file.
2. `/agile:execute docs/sprints/<sprint-slug>.md` — TDD. Always run `php artisan test` and (for frontend sprints) `npm run build` before declaring done.
3. Append to `docs/system.md`, archive the story, delete the sprint plan, run the commit script.
4. Goto 1.

## Useful commands

- `php artisan test` — full test suite (uses SQLite in-memory).
- `php artisan migrate:fresh --seed --force` — rebuild MariaDB and seed projects (db = `central_planning`, user/pass = `central_planning`).
- `php artisan make:admin <email>` — create the first human admin.
- `php artisan make:agent <email>` then `php artisan agent:token <email> --ability=*` — create an agent and issue a Sanctum token.
- `npm run dev` / `npm run build` — Vite dev server / production build for the SPA.
- `/home/erik/git/devilsberg-code/private-claude-plugins/agile/skills/commit/commit.sh "<msg>"` — stage all, commit with timestamp, push (push will fail until a remote is configured).

## Known gotchas

- Fortify stores 2FA secrets with `Crypt::encrypt()` (serialised). Use `Crypt::encrypt()` / `Crypt::decrypt()` in our code that touches `two_factor_secret` / `two_factor_recovery_codes`. Not `encryptString()`.
- `routes/api.php` is guarded by `auth:sanctum`. Sanctum's guard chain still recognises session-authed humans, so existing browser/admin tests pass without tokens.
- `withoutVite()` in test `setUp()` is needed for any feature test that renders a view containing `@vite(...)` — otherwise the test fails with `ViteManifestNotFoundException` unless `public/build/manifest.json` exists.
- `users.password` is nullable so agents can exist without a password. `make:admin` still demands a password.
- Auto-mode toggles in/out throughout the session. When clarifying, prefer `AskUserQuestion`.

## Memory

Long-term memories live in `~/.claude/projects/-home-erik-git-devilsberg-code-central-planning/memory/` — check `MEMORY.md` before deciding architecture or style questions that may have come up before.
