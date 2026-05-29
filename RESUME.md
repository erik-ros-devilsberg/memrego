# Resume

This file describes the in-flight state of the central-planning hub so the next
Claude session can pick up cleanly. Update it whenever you stop mid-flow.

## Active goal

`implement the remaining stories (shape, execute, wrap) one by one. wrap sprints and commit between sprints. do everything in the main thread. use the agile plugin.`

The stop hook re-asserts this every turn. Keep cycling through `docs/user-stories/backlog/` in order.

## Where we are right now (2026-05-29)

Story 07 (`projects-overview-dashboard`) is **done, wrapped, and committed**.

Currently working autonomously through the remaining backlog (08 → 14), shaping/executing/wrapping/committing each in turn. Erik has stepped away.

- All tests green: `php artisan test` (55), `npm run test:vue` (4 in Overview.spec.js), `npm run build` succeeds.
- Next user story: `08-project-detail-page`.

## Completed sprints (committed locally)

Reverse chronological. Push has been failing because **no git remote is configured** — every sprint is committed locally and the push step warns.

1. Laravel bootstrap — `laravel-bootstrap`
2. Human auth with TOTP 2FA via Fortify — `human-auth-totp-2fa`
3. Projects + roles + ProjectPolicy + REST API — `projects-with-roles-and-policy` (stories 06 + 03)
4. Sanctum agent API auth + `EnsureTokenAbility` middleware — `agent-api-auth-with-sanctum`
5. Vue dashboard shell — `vue-dashboard-shell`
6. Projects overview dashboard — `projects-overview-dashboard` (story 07)

Authoritative system documentation lives in `docs/system.md` — read it before designing.

## Remaining backlog (in original order)

- `08-project-detail-page.md`
- `09-user-story-resource.md`
- `10-user-story-management-ui.md`
- `11-sprint-resource.md`
- `12-sprint-shaping-and-approval-ui.md`
- `13-agent-api-endpoints.md`
- `14-project-goals-and-priorities.md`

Note: story 13 (agent API endpoints) depends on 09 and 11 being done first — keep that ordering.

## Per-cycle workflow

Per `CLAUDE.md`:

1. `/agile:shape <story-slug>` — review the user story, ask clarifying questions only if genuinely ambiguous, write the plan file.
2. `/agile:execute docs/sprints/<sprint-slug>.md` — TDD. Always run `php artisan test`, `npm run test:vue`, and (for frontend sprints) `npm run build` before declaring done.
3. Append to `docs/system.md`, archive the story, delete the sprint plan, run the commit script.
4. Goto 1.

## Useful commands

- `php artisan test` — full PHP suite (SQLite in-memory).
- `npm run test:vue` — Vitest component suite (jsdom, see `vitest.config.js`).
- `npm run build` — production Vite build for the SPA.
- `php artisan migrate:fresh --seed --force` — rebuild MariaDB and seed projects (db = `central_planning`).
- `php artisan make:admin <email>` — create the first human admin.
- `php artisan make:agent <email>` then `php artisan agent:token <email> --ability=*` — create an agent and issue a Sanctum token.
- `/home/erik/git/devilsberg-code/private-claude-plugins/agile/skills/commit/commit.sh "<msg>"` — stage all, commit with timestamp, push (push will fail until a remote is configured).

## Known gotchas

- Fortify stores 2FA secrets with `Crypt::encrypt()` (serialised). Use `Crypt::encrypt()` / `Crypt::decrypt()` for `two_factor_secret` / `two_factor_recovery_codes`. Not `encryptString()`.
- `routes/api.php` is guarded by `auth:sanctum`. Sanctum's guard chain still recognises session-authed humans, so browser/admin tests pass without tokens — and same-origin SPA `fetch` carries the session cookie (see `resources/dashboard/api.js`).
- `withoutVite()` in test `setUp()` is needed for any feature test that renders a view containing `@vite(...)`.
- `users.password` is nullable so agents can exist without a password. `make:admin` still demands a password.
- Vitest uses a **standalone** `vitest.config.js` (not `vite.config.js`) to keep `laravel-vite-plugin`/`@vite()` out of unit tests. Component specs stub `fetch` and `router-link`.
- Dashboard views consume the API through `apiGet()` in `resources/dashboard/api.js` (throws `ApiError` on non-2xx). Every data view follows the loading → error/empty/content contract.
- Auto-mode toggles in/out throughout the session. When clarifying, prefer `AskUserQuestion`.

## Memory

Long-term memories live in `~/.claude/projects/-home-erik-git-devilsberg-code-central-planning/memory/` — check `MEMORY.md` before deciding architecture or style questions that may have come up before.
