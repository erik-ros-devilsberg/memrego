# Resume

This file describes the in-flight state of the central-planning hub so the next
Claude session can pick up cleanly. Update it whenever you stop mid-flow.

## Active goal

`implement the remaining stories (shape, execute, wrap) one by one. wrap sprints and commit between sprints. do everything in the main thread. use the agile plugin.`

The stop hook re-asserts this every turn. Keep cycling through `docs/user-stories/backlog/` in order.

## Where we are right now (2026-05-29)

**Mid-execution of story 12 (`sprint-shaping-and-approval-ui`).** The sprint plan is `status: in-progress`. Execution is partway through:

- ✅ Task 1 — Sprint API `index` extended with `shaped_by_name` + `stories_count` (test passing).
- ⏳ Task 2 — `components/SprintList.vue` (grouped by status: Proposed / Approved+In progress / Recent), mount into ProjectDetail's "sprints" slot. **Next up.**
- ⏳ Task 3 — `views/SprintDetail.vue` at `/projects/:slug/sprints/:sprintSlug`: editable detail (name/goal/risks + `{text,done}` checklist editor for criteria & tasks), save via `apiPatch`, approve + cancel(confirm), linked-story click-through; add router route.
- ⏳ Task 4 — append BEM CSS, run Pint + both suites, finalize status.

Last green run: `php artisan test` (85), `npm run test:vue` (28). Resume by continuing the TDD cycle on Task 2.

**Key product direction from Erik this session:** keep it loose — no pre-emptive guardrails/restrictions he didn't ask for. Sprint status is a validated set with **free transitions** (no state machine). Sprints are **not** shown to clients and agents don't use the dashboard, so the sprint UI has **no permission gating** (no `can` block). See memory `no-unrequested-restrictions`.

## Completed sprints (committed locally)

Reverse chronological. Push has been failing because **no git remote is configured** — every sprint is committed locally and the push step warns.

1. Laravel bootstrap — `laravel-bootstrap`
2. Human auth with TOTP 2FA via Fortify — `human-auth-totp-2fa`
3. Projects + roles + ProjectPolicy + REST API — `projects-with-roles-and-policy` (stories 06 + 03)
4. Sanctum agent API auth + `EnsureTokenAbility` middleware — `agent-api-auth-with-sanctum`
5. Vue dashboard shell — `vue-dashboard-shell`
6. Projects overview dashboard — `projects-overview-dashboard` (story 07)
7. Project detail page — `project-detail-page` (story 08)
8. User story resource — `user-story-resource` (story 09)
9. User story management UI — `user-story-management-ui` (story 10)
10. Sprint resource — `sprint-resource` (story 11)

Authoritative system documentation lives in `docs/system.md` — read it before designing.

## Remaining backlog (in original order)

- `12-sprint-shaping-and-approval-ui.md` — **in progress** (see above)
- `13-agent-api-endpoints.md`
- `14-project-goals-and-priorities.md`

Note: story 13 (agent API endpoints) depends on 09 and 11 being done (they are) — and conceptually on 12's review surface.

## Per-cycle workflow

Per `CLAUDE.md`:

1. `/agile:shape <story-slug>` — review the user story, ask clarifying questions only if genuinely ambiguous, write the plan file.
2. `/agile:execute docs/sprints/<sprint-slug>.md` — TDD. Always run `php artisan test`, `npm run test:vue`, and (for frontend sprints) `npm run build` before declaring done.
3. `/agile:wrap-sprint` — append to `docs/system.md` (update topic sections, don't append chronologically), archive the story, delete the sprint plan.
4. `/agile:commit <msg>` — runs the commit script.
5. Goto 1.

## Useful commands

- `php artisan test` — full PHP suite (SQLite in-memory).
- `npm run test:vue` — Vitest component suite (jsdom, see `vitest.config.js`).
- `npm run build` — production Vite build for the SPA.
- `php artisan migrate:fresh --seed --force` — rebuild MariaDB and seed projects (db = `central_planning`).
- `vendor/bin/pint <files>` — PHP linter (Laravel preset). No JS linter is configured.
- `php artisan make:admin <email>` — create the first human admin.
- `php artisan make:agent <email>` then `php artisan agent:token <email> --ability=*` — create an agent and issue a Sanctum token.
- `/home/erik/git/devilsberg-code/private-claude-plugins/agile/skills/commit/commit.sh "<msg>"` — stage all, commit with timestamp, push (push fails until a remote is configured).

## Known gotchas

- **Auth is Sanctum SPA (cookie/session) mode**, not same-origin session. SPA and API are sibling subdomains; `bootstrap/app.php` calls `statefulApi()`; `config/cors.php` sets `supports_credentials`; `.env.example` documents `SANCTUM_STATEFUL_DOMAINS`/`SESSION_DOMAIN`/`SESSION_SAME_SITE`/`CORS_ALLOWED_ORIGINS`. The cross-subdomain cookie path can't be fully exercised on one local origin — verify before deploy. See `CLAUDE.md` "Auth model".
- **SPA write layer**: `resources/dashboard/api.js` has `apiGet` + `apiSend`/`apiPost`/`apiPatch`/`apiDelete`. Writes prime `GET /sanctum/csrf-cookie`, read the `XSRF-TOKEN` cookie with a tiny inline helper (**no cookie library**), send it as `X-XSRF-TOKEN`, and use `credentials: 'include'`. Throws `ApiError` (carries parsed body) on non-2xx for inline 422 handling.
- **No transition guards on sprint status** — `SprintStatus` is just a constant set validated by `Rule::in`. (`UserStoryStatus` still has its older transition guard incl. the `reopen` rule; Erik dislikes that rule — removal was offered but not yet done.)
- `routes/api.php` is guarded by `auth:sanctum`; `actingAs($user)` works in feature tests. Nested resources use scoped slug binding (`->scoped([...])` / `scopeBindings()`).
- Fortify stores 2FA secrets with `Crypt::encrypt()` (serialised) — use `Crypt::encrypt()`/`Crypt::decrypt()`, not `encryptString()`.
- `withoutVite()` in test `setUp()` is needed for any feature test that renders a view containing `@vite(...)`.
- `users.password` is nullable so agents can exist without a password; `make:admin` still demands one.
- Vitest uses a **standalone** `vitest.config.js`. Component specs stub `fetch` and `router-link`; for writes, set a `document.cookie = 'XSRF-TOKEN=...'` in `beforeEach` so `apiSend` skips the priming call. Mock `useRouter` via `vi.hoisted` (see `StoryEdit.spec.js`).
- Patterns to mirror for story 12: `StoryList.vue` (list + ProjectDetail slot) and `StoryEdit.vue` (editable detail + router + delete-confirm). `storyStatus.js`/`text.js` are shared helpers.

## Memory

Long-term memories live in `~/.claude/projects/-home-erik-git-devilsberg-code-central-planning/memory/` — check `MEMORY.md` first. Notable: `no-unrequested-restrictions` (don't add guardrails Erik didn't ask for).
