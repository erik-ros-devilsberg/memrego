# System Documentation

This file is maintained by `/agile:wrap-sprint`. Each section describes one completed sprint — what was built, why, and key decisions made. Read this to understand the system without reading all the code.

## Laravel Bootstrap (2026-05-22)

Stood up the Laravel application at the repo root. This is the foundation every later story builds on.

**What was built**

- A fresh latest-stable Laravel app, installed via `composer create-project` and merged into the repo root alongside the existing `CLAUDE.md`, `docs/`, and `.claude/`.
- `.env.example` configured for MariaDB (`DB_CONNECTION=mariadb`, db `central_planning`).
- `routes/web.php` serves `GET /` from `resources/views/placeholder.blade.php`, a minimal HTML shell containing the text "Devilsberg Central Planning" and "login required".
- `tests/Feature/HomePageTest.php` asserts the placeholder route returns 200 and renders the placeholder text. The PHPUnit suite uses SQLite in-memory (default Laravel `phpunit.xml`) so the suite does not require MariaDB.
- `README.md` documents local setup (composer install, npm install, create DB, copy env, generate key, migrate, serve).
- `CLAUDE.md` "Commands" section lists the working dev commands.

**Key decisions**

- Tests run on SQLite in-memory; only local dev and production hit MariaDB. This keeps the test suite hermetic and cheap to run in CI.
- The Blade view is intentionally a stand-alone HTML file with no layout, no CSS, no Vue mount. Auth, the Blade public shell, and the Vue dashboard get layered on in later sprints.
- No Tailwind: the welcome view's default Tailwind dependency is bypassed by serving the new `placeholder` view instead. The CSS strategy (BEM adapted from `../devilsberg.com`) lands when the public shell story lands.

## Human Auth with TOTP 2FA (2026-05-22)

Layered mandatory email + password + TOTP 2FA on top of the bootstrap. Built on `laravel/fortify`; no Inertia, no Livewire, no Jetstream.

**What was built**

- `composer require laravel/fortify`; `FortifyServiceProvider` registered in `bootstrap/providers.php`. The Fortify config enables `twoFactorAuthentication` and `resetPasswords` (added by story 18); registration, email verification, profile updates, and passkeys remain disabled (the passkeys migration was deleted).
- `users` table gains the standard Fortify columns (`two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`) plus an `is_admin` boolean. The roles sprint will replace `is_admin` with a proper roles table — there is a TODO in the migration.
- `App\Models\User` uses `Laravel\Fortify\TwoFactorAuthenticatable`; `two_factor_*` columns are hidden in serialisation.
- `php artisan make:admin {email} {--password=} {--name=}` creates an admin user. Public registration is disabled (`/register` is 404).
- `routes/web.php` defines `/`, `/dashboard`, and the `/two-factor/setup` enrolment routes. The standard Fortify routes (`/login`, `/logout`, `/two-factor-challenge`, `/user/two-factor-*`) come from the package.
- `App\Http\Middleware\EnsureTwoFactorConfirmed` was originally the enrolment gate on `/dashboard`: if `two_factor_confirmed_at` is null, redirect to `/two-factor/setup`. **Removed from the route stack for the POC (story 20, 2026-07-05)** because the setup flow renders no QR and locked freshly-created admins out. The class file is kept intact (unregistered) for story 19 to rewire behind an optional 2FA flow; the setup routes/controller are untouched.
- `App\Http\Controllers\TwoFactorSetupController` generates the secret + 8 recovery codes on first GET, renders QR (otpauth URL) + recovery codes, and verifies the submitted TOTP code on POST. Uses `Crypt::encrypt()` / `Crypt::decrypt()` so the values are interchangeable with Fortify's own enable-2FA action.
- Minimal Blade views: `auth/login`, `auth/two-factor-setup`, `auth/two-factor-challenge`, `dashboard`. Semantic HTML, no CSS yet — styling lands with the public shell.
- Login rate-limiting is Fortify's default: 5 attempts per minute per `email|ip` key.

**Password reset (story 18, 2026-07-07)**

- `Features::resetPasswords()` exposes Fortify's `password.request/email/reset/update` routes. `FortifyServiceProvider` binds `requestPasswordResetLinkView` → `auth/forgot-password`, `resetPasswordView` → `auth/reset-password`, and wires `Fortify::resetUserPasswordsUsing(ResetUserPassword::class)` (the published `app/Actions/Fortify/*` classes already existed but were unbound in this login+2FA-only setup).
- The two views `@extends('auth.layout')` and reuse the existing `.auth-card__*` / `.auth-form` / `.field` BEM classes — no new CSS. `login` gains a "Forgot password?" link.
- **Non-enumeration.** `App\Http\Responses\PasswordResetLinkGenericResponse` overrides Fortify's `FailedPasswordResetLinkRequestResponse`: an unknown/unresettable address flashes the *same* `passwords.sent` status as a valid one instead of Fortify's default "we can't find a user" validation error, so the form can't reveal whether an account exists.
- **2FA is untouched by a reset** — `ResetUserPassword` only rehashes `password`; `two_factor_secret`/recovery codes survive, so a reset user with 2FA still hits the challenge on the next login.
- Reset emails go through the configured mailer (`MAIL_*`); confirm `MAIL_MAILER`/from-address in the target env or the link email silently no-ops.
- Story 18 was written before story 22 retired agent accounts; its original agent-safety clause (don't leak agent emails) was dropped — there are no passwordless agent users anymore.

**Tests**

`tests/Feature/Auth/` covers: the `make:admin` happy path, duplicate email, short password, invalid email; the login page renders; the unauthenticated `/dashboard` redirects to `/login`; wrong password keeps the user out; no `/register` route; logout invalidates the session; **first-time login reaches `/dashboard` without 2FA** (inverted by story 20 — was a setup redirect); setup page renders QR + codes; invalid setup code is rejected; valid setup code finalises enrolment and reaches `/dashboard`; subsequent login routes to `/two-factor-challenge`; invalid TOTP at the challenge is rejected; valid TOTP completes login; recovery codes are accepted once and rejected on reuse. `PasswordResetTest` covers the reset flow: forgot/reset pages render, login links to forgot-password, a valid email sends the `ResetPassword` notification, an unknown email gets the same response and sends nothing, a valid token resets the password and lets the user authenticate, an invalid token is rejected, and a reset preserves the 2FA challenge on next login.

**Key decisions**

- **Fortify, not hand-rolled.** It is the canonical Laravel choice for plain backend auth + 2FA without Inertia/Livewire. Recovery code single-use is built in.
- **Force enrolment via middleware, not via Fortify.** Fortify does not force 2FA enrolment; it only challenges if the secret is set. Our `EnsureTwoFactorConfirmed` middleware redirected authed-but-not-confirmed users to `/two-factor/setup`; `two_factor_confirmed_at` is the canonical "enrolment complete" signal. **Superseded for the POC (story 20): enrolment is no longer forced** — 2FA becomes optional under story 19. The `two_factor_confirmed_at` signal and the setup/challenge machinery remain in place.
- **`Crypt::encrypt`, not `Crypt::encryptString`.** Fortify's `TwoFactorLoginRequest::hasValidCode()` uses `decrypt()` (serialised). Storing the secret with `encryptString` looked fine until the challenge route exploded with an `unserialize()` error. Lesson learned: mirror Fortify's internals exactly when storing values it later reads.

## Projects with Roles and Policy (2026-05-22)

Landed the central organising entity — `Project` — together with the role model and authorization pattern every later resource will copy.

**Data model**

- `projects(id, slug unique, name, description, status, repo_url nullable, goals nullable, priorities nullable, config json, timestamps)`. `goals`/`priorities` (added story 14) are nullable markdown text — prose framing above the story/sprint layer, no lifecycle. (The original `kind` enum column — `brand`/`agentic`/`oss`/`internal` — was **removed in story 21**; it was too rigid for real clients. Flexible, client-defined categorisation is a future story.)
- `project_user(id, project_id, user_id, role, timestamps)` with a unique compound index on `(project_id, user_id)`. `role` is `team` or `client`.
- `users.is_admin` (added in the auth sprint) is the global super-user flag. Erik is admin. The pivot's `role` column scopes non-admins to specific projects.
- `Project::users()` and `User::projects()` are symmetric belongs-to-many with `withPivot('role')` and `withTimestamps()`.

**Roles, projects, and policies — the canonical pattern**

This is the pattern every later resource (user stories, sprints, agent tokens) follows.

- **Global gate.** `App\Policies\*::before(User $user, string $ability)` returns `true` when `$user->is_admin`. That short-circuits every per-resource check for admins.
- **Membership query.** Each policy resolves the calling user's role for the resource via the pivot. For Project, that is `project_user.role`.
- **Per-method rules.** `view`: any membership. `update`: `role === 'team'`. `create`/`delete`: admin only (handled by `before`, so the methods just `return false`).
- **Existence privacy.** Controllers return `404` for non-attached reads (rather than `403`) so unauthorised callers cannot enumerate slugs. Write operations on attached-but-unauthorised resources return `403`.
- **Policy discovery.** Laravel's `Model` ↔ `Policy` auto-discovery is sufficient (`App\Models\Project` ↔ `App\Policies\ProjectPolicy`); no explicit registration in `AppServiceProvider`.

**Endpoints**

`routes/api.php` (registered via `withRouting(api: ...)` in `bootstrap/app.php`) is guarded by the `auth` (web/session) middleware. Story 04 swaps that for `auth:sanctum` so agent tokens work alongside session-authed humans.

- `GET /api/projects` — admin returns all; non-admin returns only attached.
- `GET /api/projects/{slug}` — admin always; non-admin returns 404 unless attached.
- `POST /api/projects` — admin only.
- `PATCH /api/projects/{slug}` — admin or team-role member. Writes `name`/`description`/`status`/`repo_url`/`config` and (story 14) `goals`/`priorities`, all via `UpdateProjectRequest`; the product owner writes, everyone else reads. Agent tokens cannot reach this route at all (`authvia:session`).
- `DELETE /api/projects/{slug}` — admin only; sets `status = 'archived'` (never hard-deletes).

**Read shape — `ProjectResource` (story 14).** All five `ProjectController` responses serialise through `App\Http\Resources\ProjectResource` (the first resource class in the app; other resources still hand-wrap). It emits the explicit field set plus `goals`/`priorities` and a `can: {update}` block derived from `ProjectPolicy` — the same convention the story resource's `present()` helper uses, so the SPA renders read-only vs editable from policy rather than re-deriving it. The `{data: ...}` envelope is unchanged (single resource and `::collection` both wrap in `data`). **No agent-facing project read path exists** — `/api/agent/*` exposes only stories, submissions, and sprints under a project, never the project resource, so story 14's "agents read goals via the existing project read path" criterion has no endpoint behind it; a read-only `GET /api/agent/projects/{slug}` is an open follow-up.

**Seeding**

`ProjectSeeder` is idempotent (uses `updateOrCreate` by slug) and creates: devilsberg-com, kopplr-werkt, 1m-news, crew-craft, devilsberg-os, db-content-machine, dcree, sollicitatie-machine. `DatabaseSeeder::run()` calls it.

**Key decisions**

- **No `spatie/laravel-permission`.** Story 03 suggests it. Our needs are narrow: one global flag (`users.is_admin`) plus one per-project role on a pivot. Spatie's permissions table and team-scoping would carry weight we do not use. Re-evaluate when fine-grained permissions (`stories.update`, `sprints.delete`) are actually needed.
- **Pivot role enum is just `team` / `client`.** The `admin` role lives on the user (global), and `agent` lives on API tokens (story 04). Keeping the pivot to non-admin humans avoids confusing overlap.
- **`config` JSON column.** Per-project dashboard tweaks land here without a schema change. Cheap to extend.
- **`auth` middleware for now.** Sanctum lands in story 04 and the only change is `auth` → `auth:sanctum`.

## Agent API Auth with Sanctum (2026-05-22)

Agents authenticate to the REST API with Sanctum personal access tokens carrying project-scoped abilities. Session-authed humans keep working unchanged.

> **Superseded by story 25 (2026-07-08).** The token-ability model below — the
> `project:<slug>:<resource>:<action>` abilities, the `*` wildcard, and the
> `EnsureTokenAbility` middleware — is **retired**. A token now carries only a
> `project:<slug>` scope, and the agent surface authorizes each request by the
> owner's live role. See *Agent Authorization: Owner Role + Project Scope* for the
> current model; the ability-format and middleware bullets here are historical.

> **Reworked by story 22 (2026-07-07).** Agents are no longer accounts. An agent
> is a **scoped token issued to a human user** and dropped into the agent repo's
> local config; the agent acts *as that human*, bounded by the token's
> abilities. The `is_agent` flag and the `make:agent` command were removed, and
> "only a human approves" is now enforced by auth mechanism (session vs personal
> access token) rather than a user flag. The bullets below reflect the current
> state. The dedicated `/api/agent/*` endpoint surface and route-level ability
> enforcement remain a follow-up (story 22, part two).

**Data model**

- There is **no agent user and no `is_agent` flag**. An agent is a
  `personal_access_tokens` row (Sanctum's standard table) belonging to a human
  `User` (`App\Models\User` uses `HasApiTokens`). `users.password` stays
  nullable (a harmless leftover of the old agent model).

**Commands**

- `php artisan agent:token {email} {--name=cli} {--ability=*}` — issue a scoped
  Sanctum token to an existing **human** user (no `is_agent` gate) and print the
  plaintext token once. There is no `make:agent` — an agent is just a token.

**Ability format**

`project:<slug>:<resource>:<action>`. Examples:

- `project:devilsberg-os:stories:read`
- `project:devilsberg-os:sprints:write`
- `project:1m-news:status:report`

The wildcard `*` grants every action — reserved for an admin agent only, used sparingly.

**`EnsureTokenAbility` middleware (alias `ability`)**

A reusable middleware (`App\Http\Middleware\EnsureTokenAbility`) checks the current Sanctum token carries the required ability. Templates may include `project:` and the middleware resolves the `{slug}` placeholder from the route's `{project}` binding so the same template is reused across routes:

```php
Route::middleware('ability:project:stories:read')
    ->get('/api/projects/{project:slug}/stories', ...);
```

The token must carry the exact resolved ability (e.g. `project:devilsberg-os:stories:read`) or the wildcard `*`. Otherwise 403.

**Routes**

- `GET /api/whoami` — Sanctum-auth probe returning id, email, name, `is_admin`, an `auth` marker (`token` for an agent's personal access token, `session` for a human at the dashboard), and the token abilities. (Story 22 dropped the `is_agent` field and added the `auth` marker.) **Since story 22 part 2 this route is session-only; the agent equivalent is `GET /api/agent/whoami`** — see *Agent API Surface and Auth Separation* below.
- `/api/projects` endpoints moved from `auth` to `auth:sanctum`. **Story 22 part 2 made the whole human API session-only** (`authvia:session`); personal access tokens now live exclusively under `/api/agent/*`. The "existing token tests continue to pass" note below was intentionally reversed then — those tests moved to session auth.

**Deactivation**

For this sprint, "deactivate an agent" = delete all its tokens (`$user->tokens()->delete()`). Tests verify that a token rejected after deletion returns 401. A richer revoke/disable flow comes later when the admin UI exists.

**Human SPA cookie auth + CSRF (added story 10)**

Two auth modes coexist on one Sanctum install — agents use bearer tokens (above); the human dashboard SPA uses **Sanctum SPA (cookie/session) mode**. Rationale and config live in `CLAUDE.md` (the SPA and API are sibling subdomains, session cookie scoped to the shared parent, httpOnly so XSS can't read it). Token auth is CSRF-immune; cookie auth is not, so the SPA's write path is CSRF-protected.

- `bootstrap/app.php` calls `$middleware->statefulApi()`: requests from a configured stateful domain are treated as cookie-authed (and get CSRF), everything else falls back to token auth. Existing token tests are unaffected (test requests aren't stateful).
- `config/cors.php` (new) sets `supports_credentials => true` with explicit origins from `CORS_ALLOWED_ORIGINS`; paths cover `api/*` and `sanctum/csrf-cookie`.
- `.env.example` documents `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN` (`.parent` in prod), `SESSION_SAME_SITE=lax` (sibling subdomains are same-site), `CORS_ALLOWED_ORIGINS`.
- **No cookie library** on the frontend — the SPA reads `XSRF-TOKEN` with a tiny inline helper (see the User Story Management UI section).
- **Deploy caveat:** the cross-subdomain cookie/CORS path can't be fully exercised on a single local origin; verify against a real subdomain setup before deploy.

**Key decisions**

- **Token abilities, not policies, scope agents to projects.** Humans get scope from the `project_user` pivot + `ProjectPolicy`. Agents get scope from token abilities. ~~They're orthogonal so we can mix them — e.g. an admin agent (token with `*`) calls the API as if it were Erik.~~ **Retired by story 22 part 2:** a token — even a `*` wildcard — can no longer reach the human API at all. The two surfaces are strictly separated (see below).
- **`*` is the only escape hatch.** No "agent role" on the user model, no "team agent" concept. Either the token has the specific ability or it has `*`.
- **Nullable password column.** Required so agents can exist without a password. Humans still set one via `make:admin`.

## Agent API Surface and Auth Separation (2026-07-07)

Story 22 part 2. The dedicated agent endpoint surface plus strict two-way separation between the two auth mechanisms Sanctum supports. Personal access tokens (agents) now live exclusively under `/api/agent/*`; the human dashboard API is session-only.

> **Partly superseded by story 25 (2026-07-08).** The two-way `authvia`
> separation described here is unchanged and current. But the per-route
> `ability:project:<resource>:<action>` middleware and the "controller runs no
> membership policy" design were **replaced**: routes now use a single
> `project.scope` gate and the agent controllers authorize by the owner's live
> role. See *Agent Authorization: Owner Role + Project Scope*.

**`EnsureAuthMechanism` middleware (alias `authvia`)**

`App\Http\Middleware\EnsureAuthMechanism` runs after `auth:sanctum` and polices *which* mechanism authenticated the request:

- `authvia:token` — caller must hold a `PersonalAccessToken` (an agent). A session request is 403.
- `authvia:session` — caller must be session/cookie authed (a human). A token request — including a `*` wildcard — is 403.

A mismatch is always 403 (authenticated, wrong surface), never 401. Sanctum gives session-authed users a `TransientToken`, so the `instanceof PersonalAccessToken` check cleanly distinguishes the two.

**Routes**

- Human group gains `authvia:session` alongside `auth:sanctum`. `/api/whoami` and all `/api/projects/*` (stories, sprints, submissions) are now session-only.
- New agent group: `Route::prefix('agent')->middleware(['auth:sanctum', 'authvia:token'])`.
  - `GET /api/agent/whoami` — reuses `WhoamiController`; returns identity + token abilities (`auth: token`).
  - `GET|POST /api/agent/projects/{slug}/stories`, `GET|PUT|PATCH|DELETE .../stories/{slug}` — **full CRUD**, each route carrying the matching `ability:project:stories:{read|write}` middleware. `EnsureTokenAbility` resolves the `{project}` binding into `project:<slug>:stories:<action>`.

**Agent controller (`App\Http\Controllers\Api\Agent\UserStoryController`)**

Thin and ability-scoped — it runs **no** project-membership policy (the `ability:` middleware already authorised the token). Differences from the human `UserStoryController`:

- **Blanket project-wide reads** — `index` returns the whole backlog, not a per-human view.
- **Lean payloads** — no `can` blocks, no `meta.can_create`.
- Shares `StoreUserStoryRequest`/`UpdateUserStoryRequest` (both `authorize(): true`) and the `UserStoryStatus::canTransition` guard. `store` stamps the token's owning human as `created_by`; `destroy` soft-archives (mirrors the human surface).

**Key decisions**

- **Strict separation over convenience.** Retired the "admin agent (`*`) calls the API as Erik" behaviour — a token cannot reach the human surface at all. Agent access is expressed *only* through `/api/agent/*` + token abilities, which is easier to reason about and audit.
- **One middleware, a parameter for direction.** `authvia:token|session` rather than two separate classes.
- **Reused, not forked.** The agent surface reuses `WhoamiController`, the story FormRequests, and `EnsureTokenAbility` rather than duplicating them.

**Testing**

`tests/Feature/Api/Agent/AuthSeparationTest` (both-direction separation + agent whoami) and `tests/Feature/Api/Agent/UserStoryControllerTest` (CRUD, missing-ability 403, cross-project 403, blanket index, lean payload, wildcard). `SanctumAuthTest` migrated: the token whoami probe points at `/api/agent/whoami`, and the old "wildcard token lists projects" test now asserts the token is **rejected** (403) on the human API.

**Completed by the next sprint**

Submissions and sprints agent CRUD (incl. submission triage/delete, agent-cannot-approve), and the `docs/agent-api.md` contract — see *Agent API Submissions and Sprints* below.

## Agent API Submissions and Sprints (2026-07-07)

Story 22 part 2, second sprint. Completed the v1 agent surface by adding the remaining two resource groups — **submissions** and **sprints** — each with full CRUD under `/api/agent/*`, and shipped `docs/agent-api.md`, the contract DevilsbergOS integrates against. Approval stays a human-only act throughout.

**Agent submissions (`App\Http\Controllers\Api\Agent\SubmissionController`)**

Full CRUD gated by `ability:project:submissions:{read|write}`. Deliberately **broader than the capture-only human surface**:

- `index` is the **whole project intake queue**, not filtered to the owning human.
- `update` can **triage** — it accepts a `status` change (the human `UpdateSubmissionRequest` does not). This required extending `SubmissionStatus`, which now holds `new`, `promoted`, `declined` (the earlier "triage adds these later" note is now realised). The agent-only `App\Http\Requests\Agent\UpdateSubmissionRequest` allows the `status` field.
- `destroy` is a **hard delete** (`204`), unlike the human surface which has no destroy.
- `store` reuses the human `StoreSubmissionRequest`, forces status `new`, and stamps the token's owning human as `user_id`.
- No membership policy, lean payloads (no `can` blocks).

**Agent sprints (`App\Http\Controllers\Api\Agent\SprintController`)**

Full CRUD gated by `ability:project:sprints:{read|write}`. `store`/`update` accept a `stories` slug array and reuse the human surface's story-sync + status cascade (moving a sprint to `done` cascades its stories to `done`, etc.).

- **Approval is human-only, enforced two ways:** there is **no approve route** on the agent surface, and the agent-only `Store`/`UpdateSprintRequest` validate `status` against `SprintStatus::agentAssignable()` — every status **except `approved`** — so an agent setting `status=approved` is rejected with `422`. The approval cascade can never fire from a token.
- `destroy` deletes the sprint (`204`); the human surface still has no sprint destroy.

**Shared cascade trait (`App\Http\Controllers\Concerns\SyncsSprintStories`)**

The sprint↔story `syncStories` and `cascadeStoryStatuses` logic was extracted from the human `SprintController` into a trait now used by both the human and agent sprint controllers, so the two behave identically without duplication.

**Contract doc (`docs/agent-api.md`)**

The complete agent contract: base path `/api/agent`, bearer-token auth, the ability name required per endpoint, and per-endpoint request/response examples across all three resource groups (submissions, stories, sprints). Notes the intentional asymmetry where the agent submission powers (triage + delete) exceed the human UI.

**Key decisions**

- **Approval blocked by validation, not a policy branch.** Excluding `approved` from the agent-assignable status set (a `422`) is simpler and more visible than a controller guard, and keeps the "only a human approves" rule declarative.
- **Triage states live on the shared enum.** `promoted`/`declined` were added to `SubmissionStatus` (reachable only via the agent endpoint) rather than inventing an agent-specific status vocabulary. The `status` column is a plain string, so no migration was needed.
- **Trait over duplication.** The story-sync/cascade is identical for both surfaces, so it moved to a `Concerns` trait rather than being copied into the agent controller.

**Testing**

`tests/Feature/Api/Agent/SubmissionControllerTest` (blanket queue, lean payload, missing-ability 403, cross-project 403, show, read-token-cannot-write, store stamps owner, triage via update, unknown-status 422, hard delete 204) and `tests/Feature/Api/Agent/SprintControllerTest` (index/show/store-with-stories/update-cascade/destroy, read-token-cannot-write, and three approval guards: update→approved 422, store→approved 422, no approve route 404). Full suite green (156 tests, 419 assertions). Also restored the empty `tests/Unit/` directory (missing from the tree, which broke the unqualified `php artisan test`).

## Vue Dashboard Shell (2026-05-22)

Stood up the dashboard as a Vue 3 SPA mounted under `/dashboard`. No SSR, no Tailwind. Real data lands in later sprints; this shell exists so the public Blade pages and the SPA can evolve in parallel.

**Stack**

- Vue 3 + Vue Router (`createWebHistory('/dashboard')`).
- `@vitejs/plugin-vue` registered in `vite.config.js`. Tailwind packages (`@tailwindcss/vite`, `tailwindcss`) were uninstalled.
- Vite entries: `resources/css/app.css` and `resources/dashboard/app.js`. Build output lands in `public/build/` (ignored by git via the standard Laravel `.gitignore`).

**File layout**

```
resources/
  dashboard/
    app.js              # Vue entry; mounts createApp on #app
    App.vue             # shell (header, router-view, hidden logout link)
    router.js           # createRouter with /, /projects
    views/
      Overview.vue
      Projects.vue
  css/
    app.css             # imports devilsberg/* + dashboard-specific tweaks
    devilsberg/
      base.css
      components.css
      layout.css
  views/
    dashboard.blade.php # SPA shell with @vite + __DASHBOARD_BOOT__
```

**Routing**

`routes/web.php` has both `GET /dashboard` and `GET /dashboard/{any}` (regex `.*`) pointing at the same `dashboard` Blade view — Vue Router handles the rest client-side. The group is guarded by `auth` alone (unauthenticated visitors are redirected to `/login`). It was originally also guarded by `EnsureTwoFactorConfirmed`, which redirected unconfirmed users to `/two-factor/setup`; that gate was removed for the POC in story 20, and the root `/` route now sends any authenticated user straight to the dashboard regardless of 2FA state.

**Bootstrapping user data**

The Blade view writes a `window.__DASHBOARD_BOOT__` JSON blob containing `{ user: { id, name, email, is_admin } }`. The SPA reads it on mount instead of calling `/api/whoami`. The hidden `<form id="dashboard-logout-form">` POSTs to `/logout` so the SPA can sign the user out without a separate JS dependency.

**CSS strategy**

`base.css`, `components.css`, `layout.css` are copied verbatim from `../devilsberg.com/src/css/` into `resources/css/devilsberg/`. The hub stylesheet imports them and adds a small `.dashboard-shell` BEM block. The font URL (`/fonts/LEMONMILK-Medium.otf`) is unresolved at build time — Vite emits a warning and leaves the reference in place; we ship the font when the dashboard needs it.

**Testing pattern**

Feature tests that render the `dashboard` Blade view call `$this->withoutVite()` in `setUp()` so they do not require a `public/build/manifest.json`. Tests verify routing + middleware only; Vue logic is not exercised in PHPUnit.

**Key decisions**

- **No Tailwind.** Removed cleanly from `package.json` and `vite.config.js`. We commit to BEM + the central stylesheet for the long haul; later UI sprints extend `resources/css/devilsberg/` rather than reaching for utility classes.
- **Boot blob, not whoami call.** Putting the user JSON in the page avoids a flash of unauthed UI and one round-trip on first paint. The SPA can still hit `/api/whoami` if it needs richer data later.
- **Hidden logout form, not fetch().** The dashboard sends a real form POST through Blade's CSRF token, so we do not need to bootstrap an Axios + CSRF dance just to sign out.


## Projects Overview Dashboard (2026-05-29)

Turned `/dashboard` from a placeholder into the live "everything at a glance" landing page: a grouped card grid of every project the user can see, fetched from `GET /api/projects`.

**Data flow**

The SPA fetches data with a shared helper, `resources/dashboard/api.js`:

- `apiGet(path)` — same-origin `fetch` with `credentials: 'same-origin'` and `Accept: application/json`. Throws `ApiError(message, status, body)` on any non-2xx so views render an error state instead of silently showing nothing. This helper is the single fetch path for every dashboard view going forward.
- Sanctum's stateful guard recognises the session cookie carried by the same-origin request, so no token or CORS config is needed for browser fetches. No issues surfaced in the build; the fallback (`Sanctum::routes()` / explicit stateful domains) was not needed.

`Overview.vue` owns three reactive flags — `loading`, `error`, `projects` — and a `load()` function called `onMounted` and re-callable by the Retry button. Projects are grouped client-side by `kind` in the order `brand → agentic → oss → internal` (unknown kinds sort last), and alphabetically by name within each group.

**View states**

Every data view in the SPA follows this contract: loading → (error with Retry | empty | content). Copy is intentionally explicit — the empty state tells non-admin users the cause is project membership, not a bug.

**Styling**

New BEM blocks live at the bottom of `resources/css/app.css`: `.projects-overview`, `.projects-overview__group`, `.project-card` (+ `__header/__title/__meta/__description/__link`), `.badge` (+ `--brand/--agentic/--oss/--internal`), `.status-dot` (+ `--active/--paused/--archived`). The grid uses `grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr))` for responsiveness — single column on narrow viewports, multi-column when there's room. No utility classes.

**Routing**

Added a `/projects/:slug` route bound to a placeholder `ProjectDetail.vue` so the overview cards' "View" links resolve today; the real per-project workspace lands in story 08.

**Testing**

Vitest is now wired up (`npm run test:vue`) with a standalone `vitest.config.js` (jsdom + `@vitejs/plugin-vue`) kept separate from `vite.config.js` so the `laravel-vite-plugin`/`@vite()` machinery stays out of unit tests. `resources/dashboard/views/__tests__/Overview.spec.js` stubs `fetch` and `router-link` and asserts the loading → success (grouped cards), empty, and error→retry transitions. A feature test (`ProjectControllerTest::test_index_returns_the_shape_the_dashboard_consumes`) pins the `/api/projects` JSON shape the SPA depends on.

**Key decisions**

- **Shared `apiGet` helper from day one.** Rather than inline `fetch` in `Overview.vue`, the helper is extracted now because stories 08–14 all consume the same API; centralising error handling keeps every view's error state consistent.
- **Grouping in the client, not the API.** `/api/projects` returns a flat list; the overview groups by kind in Vue. Keeps the API generic for agents (story 13) that don't care about UI grouping.
- **Route stub for `/projects/:slug`.** Registered now with a placeholder view so links work; the body is story 08's job.


## Project Detail Page (2026-05-29)

Built out `/dashboard/projects/:slug` (`ProjectDetail.vue`) into the per-project workspace: a metadata header plus three section slots (Goals & priorities, User stories, Sprints). The **User stories** slot is now live (renders `StoryList` — see the User Story Management UI section); Goals and Sprints remain placeholders pending stories 14/11.

**Data flow & states**

Fetches `GET /api/projects/:slug` via `apiGet`. Follows the same view contract as the overview: loading → no-access → content. The metadata header reuses the `badge` and `status-dot` blocks from story 07.

**Config-driven sections** — *superseded by the Project Page Reorganisation sprint; see that section. Retained for history.*

`project.config.dashboard_sections` (an array of section keys) controls slot order and visibility. The `sections` computed property filters the configured keys against a `SECTION_META` whitelist and falls back to the default order `['goals', 'stories', 'sprints']` when the config is absent, empty, or not an array. Each slot carries a `data-section` attribute so tests (and later sprints) can target it. Slot bodies are placeholders with a stable `.project-detail__section` wrapper so stories 09/11/14 can replace the body without touching the layout/config logic.

**Access handling — 403 vs 404**

Story text asked for a 403 + no-access page. The API deliberately returns **404** for non-visible projects (don't leak existence — established in the Projects-with-Roles sprint). Decision: keep the 404 behaviour and have the SPA treat 403, 404, and any other fetch failure as "no access", rendering a single friendly page. The API contract is unchanged.

**Testing**

`resources/dashboard/views/__tests__/ProjectDetail.spec.js` covers metadata render, default section order, a `dashboard_sections` config that hides + reorders sections, and the no-access state on a 404.

**Key decisions**

- **Slots are placeholders with a stable wrapper.** Keeps stories 09/11/14 cheap — they swap a slot body, not the page.
- **404 stays; SPA absorbs it.** Honours the existing don't-leak-existence design rather than weakening the API to match the story's "403" wording.


## User Story Resource (2026-05-29)

The hub is now the source of truth for user stories. A `UserStory` belongs to a project and is reachable via a project-scoped REST API. First of the two data-model backbones (sprints, story 11, is the second).

**Schema** (`user_stories`)

`id`, `project_id` (FK, cascade delete), `slug`, `title`, `description` (markdown), `acceptance_criteria` (markdown), `status`, `created_by` (nullable FK to users, set null on user delete), timestamps. A composite `unique(['project_id', 'slug'])` enforces per-project slug uniqueness — the same `NN-name` slug can exist on different projects.

**acceptance_criteria representation — markdown text**

Chosen over a structured JSON list. User-story acceptance criteria are human-authored prose that mirrors the `docs/user-stories/*.md` files; storing markdown keeps authoring (story 10) a plain textarea. The structured `{text, done}` checklist representation lives on **sprints** (story 11) — that's what agents tick off during execution. Keeping the two distinct avoids conflating "what we want" (story) with "what we're doing about it now" (sprint).

**Status & transitions**

Statuses: `backlog`, `shaping`, `in_sprint`, `done`, `archived` (default `backlog`). `App\Models\UserStoryStatus` holds the values plus a `canTransition($from, $to, $reopen)` guard with an allowed-transitions map. Key rule: a story cannot regress out of `done` to an active status silently — the update endpoint rejects it with 422 unless the request carries `reopen: true` (which routes `done → backlog`). The controller validates the transition before persisting.

**Model**

`UserStory` has `project()`, `creator()` (the `created_by` user), and a `scopeVisibleTo($user)` query scope that returns everything for admins and restricts others to stories whose project they're attached to.

**Policy**

`UserStoryPolicy` mirrors `ProjectPolicy`: `before()` lets admins bypass; `view` requires project membership; `create`/`update`/`delete` require `team` membership (clients are read-only). `create` takes the `Project` as a second arg (`$this->authorize('create', [UserStory::class, $project])`) since there's no story instance yet.

**API** (`/api/projects/{project:slug}/stories`)

Standard `apiResource` (index/show/store/update/destroy), registered with `->scoped(['story' => 'slug'])` so the story binds by slug **within** the parent project's `stories()` relation — a story slug from another project won't resolve. `destroy` archives (status → `archived`) rather than hard-deleting, consistent with projects. Non-visible projects return **404** everywhere (don't leak existence); a client who *can* see the project but can't write gets **403** on writes. `store` stamps `created_by` from the authenticated user.

**Edit-ability in the payload (added story 10).** Every story is serialised through a `present()` helper that appends a `can: {update, delete}` block derived from `UserStoryPolicy`, and `index` adds `meta.can_create`. This lets the SPA render read-only vs editable views from the policy instead of re-deriving permissions client-side. The flags ride on all five responses so the SPA can refresh a row's controls after a write.

**Testing**

`UserStoryControllerTest` covers CRUD, per-project visibility (404 for non-members), per-project slug uniqueness (reusable across projects), legal/illegal status transitions incl. the reopen rule, client read-only enforcement, and archive-on-destroy.

**Key decisions**

- **Markdown text for acceptance_criteria** (see above) — structured checklists are a sprint concern.
- **Scoped nested binding, not manual lookup** — `->scoped(['story' => 'slug'])` enforces the parent/child relationship at the routing layer, so cross-project slug access can't happen.
- **Reopen is explicit** — regressing a `done` story requires `reopen: true`, making an unusual action deliberate and auditable in the request.


## User Story Management UI (2026-05-29)

The dashboard's first **write** surface: humans author, edit, and triage user stories per project, on top of the story API and the SPA cookie auth described in the Sanctum auth section.

**SPA write layer (`resources/dashboard/api.js`)**

Until now the SPA was read-only (`apiGet`). Added `apiSend(method, path, body)` plus `apiPost`/`apiPatch`/`apiDelete`. Each write primes the CSRF cookie via `GET /sanctum/csrf-cookie` (skipped if `XSRF-TOKEN` is already set), reads the cookie with a tiny inline `readCookie` helper (URL-decoding it), and echoes it back as the `X-XSRF-TOKEN` header. All requests use `credentials: 'include'` (cross-subdomain); non-2xx throws `ApiError` carrying the parsed body so callers can render inline 422s. `apiGet` switched from `same-origin` to `include` to match.

**Status transitions mirrored client-side (`storyStatus.js`)**

`transitionOptions(from)` returns the current status plus its legal forward targets, mirroring `UserStoryStatus` so the inline status `<select>` only offers transitions the API will accept. `done → active` is intentionally absent (needs an explicit reopen). The API stays the source of truth and still rejects anything illegal with 422, surfaced inline.

**Components**

- `components/StoryList.vue` — mounted in ProjectDetail's stories slot. Lists stories sorted by slug; hides `done`/`archived` behind a toggle; inline status `<select>` (editable rows only) PATCHes and swaps in the server's authoritative copy; read-only rows show status as text. Driven by the API's `can`/`meta.can_create` flags.
- `components/StoryForm.vue` — "New story" modal. Slug auto-suggests from the title (via `text.js` `slugify`) until the user edits it; markdown fields get a **live preview that is just Vue text interpolation** (escaped, no markdown library — the deliberate no-dependency MVP choice); inline 422 handling; emits `created`/`close`.
- `views/StoryEdit.vue` — full edit view at route `/projects/:slug/stories/:storySlug` (`props: true`). Edits all fields, offers a reopen checkbox when the story is `done`, and deletes behind an in-component confirmation prompt (delete = soft-archive server-side, then router-push back to the project). Read-only `<dl>` rendering when the user can't update.

**Testing**

Vitest specs: `__tests__/api.spec.js` (CSRF priming, header, 422), `components/__tests__/StoryList.spec.js` + `StoryForm.spec.js`, `views/__tests__/StoryEdit.spec.js` (router mocked via `vi.hoisted`). PHP `UserStoryControllerTest` gained `can`-block / `meta.can_create` assertions.

**Key decisions**

- **No cookie/markdown libraries.** `XSRF-TOKEN` is read with ~3 lines; the markdown "preview" is escaped text interpolation. Both deliberately avoid dependencies for this MVP; a real markdown renderer is a later upgrade if needed.
- **Server is the transition authority; the client just hides illegal options.** The mirrored map is a UX convenience, not a security boundary.
- **Delete means archive.** The UI's "Delete" calls `DELETE`, which soft-archives — consistent with the API and recoverable via the done/archived toggle.


## Sprint Resource (2026-05-29)

The hub's second data-model backbone. A sprint is the shaped, ready-to-execute artifact derived from one or more user stories — agents shape it and POST it back, humans approve it, and DevilsbergOS executes against it.

**Schema** (`sprints` + `sprint_story`)

`sprints`: `id`, `project_id` (FK, cascade), `slug` (unique per project), `name`, `goal` (text), `acceptance_criteria` + `tasks` (json `{text, done}` lists, cast to array), `risks` (text, nullable), `status` (string), `shaped_by`/`approved_by` (nullable user FKs, nullOnDelete), `approved_at`, timestamps. `sprint_story` is the many-to-many pivot — named explicitly (`belongsToMany(UserStory::class, 'sprint_story')`) because Eloquent's default would be `sprint_user_story`.

**acceptance_criteria/tasks are structured checklists** (`{text, done}`), unlike user stories' markdown `acceptance_criteria`. This is the deliberate split from story 09: a story captures "what we want" (prose); a sprint captures "what we're doing about it now" (tickable items agents work through).

**Status — a constrained set, not a state machine**

`App\Models\SprintStatus` holds the five valid values (`proposed`, `approved`, `in_progress`, `done`, `cancelled`) and an `all()` for `Rule::in` validation. There are **no transition rules** — any status can move to any other so a mistake is trivial to fix. The write requests validate only that the value is in the set. (This is a deliberate contrast with `UserStoryStatus`'s transition guard; the guard approach was explicitly rejected here as unwanted friction for an internal tool.)

**Policy**

`SprintPolicy` mirrors `ProjectPolicy`/`UserStoryPolicy` (admin bypass via `before()`; view = membership; create/update/delete = `team`). The one extra ability is `approve`: only a human approves. Originally gated on the `is_agent` user flag; **since story 22 it is gated on auth mechanism** — a request whose `currentAccessToken()` is a `PersonalAccessToken` (an agent) is denied `approve` even with product-owner membership, while session (dashboard) auth is allowed.

**API** (`/api/projects/{project:slug}/sprints`)

Explicit routes (not a full `apiResource` — no `destroy`, which the story didn't ask for), grouped under `scopeBindings()` so `{sprint:slug}` resolves within its parent project: `index`, `show`, `store` (stamps `shaped_by`; accepts a `stories` array of slugs resolved + synced within the project), `update` (any field incl. status), and dedicated `approve` (stamps `approved_by`/`approved_at`) and `cancel`. Non-visible projects 404 everywhere; clients get 403 on writes; agents get 403 on approve.

**Cascading story status**

Setting a sprint's status pushes down to its linked stories: `approved` → stories `in_sprint`, `done` → `done`, `cancelled` → `backlog` (other statuses leave stories untouched). The cascade sets story status **directly** (a system action, not a user request), so it isn't subject to any user-facing story rules.

**Testing**

`SprintTest` (model relations + casts), `SprintPolicyTest` (membership + agent-cannot-approve), `Api/SprintControllerTest` (CRUD, per-project visibility, slug uniqueness, status-must-be-valid, free transitions, approve gate, and the three cascades).

**Key decisions**

- **No transition guard.** Status is a validated set with free movement — chosen over a state machine on purpose (see above).
- **Explicit routes, no destroy.** Built only what the story asked for; cancelling is the soft-stop, no hard delete.
- **Cascade is a direct set.** System-driven status changes bypass user-facing story status logic entirely.


## Sprint Shaping and Approval UI (2026-06-17)

The human supervision-on-the-edge surface for sprints: review what agents shaped, edit it, approve in one click, inspect, and cancel. Builds on the Sprint API (story 11) and the dashboard write patterns from the User Story Management UI. The **Sprints** slot in ProjectDetail is now live, leaving only Goals (story 14) as a placeholder.

**Index payload (already shipped with story 11)**

`SprintController@index` eager-loads `shapedBy:id,name` + `withCount('stories')` and flattens a `shaped_by_name` field onto each row (`stories_count` comes from `withCount`). No `can` block — sprints aren't shown to clients and agents don't use the dashboard, so the SPA renders all controls for the admin/team humans who reach it. The API still gates agent approval at the token level, unchanged.

**Status helper (`resources/dashboard/sprintStatus.js`)**

Mirrors `SprintStatus` for the SPA: `SPRINT_STATUS_LABELS` (human labels, e.g. `in_progress` → "in progress") and `SPRINT_GROUPS`, the list-view buckets in display order — **Proposed** (`proposed`), **Approved / In progress** (`approved`, `in_progress`), **Recent** (`done`, `cancelled`). Unlike `storyStatus.js` there are no transition rules to mirror (sprints move freely), so this is labels + grouping only.

**Components**

- `components/SprintList.vue` — mounted in ProjectDetail's sprints slot. Fetches `/api/projects/:slug/sprints`, buckets into the three groups (empty groups hidden), and renders one row per sprint: name, story count, status badge, shaper, created date, and an "Open" link to the detail route.
- `views/SprintDetail.vue` — route `/projects/:slug/sprints/:sprintSlug` (`props: true`). Editable name/goal/risks plus a **`{text, done}` checklist editor** for both acceptance criteria and tasks (add / remove / edit text / toggle done; items cloned from the response so edits don't touch the loaded sprint until save). Saves via `PATCH .../sprints/:slug` with inline 422s. **Approve** button shows until a sprint is approved/done/cancelled; **Cancel** (behind a confirm prompt) shows on proposed/approved sprints — both hit the dedicated `approve`/`cancel` endpoints and hydrate the fresh sprint so status and available controls update without a reload. Linked stories list through to their `StoryEdit` view.

**Styling**

New BEM blocks appended to `resources/css/app.css`: `.sprint-group`/`.sprint-row` (list) and `.sprint-detail` + `.checklist`/`.checklist__item`/`__text`/`__toggle`/`__add`/`__remove` (the reusable checklist editor). No Tailwind, no new framework.

**Testing**

`components/__tests__/SprintList.spec.js` (grouping, empty groups, row fields + Open href, empty state) and `views/__tests__/SprintDetail.spec.js` (form/checklist hydration, story click-through, add/edit/remove → PATCH body, inline 422, approve hides Approve, confirm-gated cancel, approved-sprint controls). 11 new Vue tests; full Vue suite 39 passing, Sprint PHP tests 19 passing.

**Key decisions**

- **No UI permission gating.** Per the established don't-leak / don't-over-restrict stance, admin/team humans see every control; the API's agent-cannot-approve gate is the only enforcement and is untouched.
- **Editable in any status, not frozen after approval.** A sprint stays editable even once approved — a mistake stays trivial to fix, matching `SprintStatus`'s no-transition-guard philosophy. Freezing was offered as a follow-up, not assumed.
- **Approve/cancel hydrate the response.** Both endpoints return the fresh sprint, so the view re-derives `canApprove`/`canCancel` from the new status without a round-trip reload.

## Brand Dark Foundation (2026-07-02)

> **Structure superseded** by *Dashboard CSS Architecture* (story 26): the CSS is now
> split into flat per-concern partials and `base.css` moved to `resources/css/base.css`.
> The brand *values* below (dark-first, palette, fonts) still hold; the file layout does not.

First half of the brand-aligned redesign (story 15). The hub had been built light-first (`base.css` set a ghost-white body with white cards) while the Devilsberg brand is dark-first — Onyx (`#0a0a10`) is the dominant surface with Ghost White text. This sprint flipped the foundation.

**Fonts** — The five brand font files (`LEMONMILK-Light/Medium/Bold.otf`, `OpenSans-VariableFont_wdth,wght.ttf`, `Streetag-Regular.ttf`) were copied into `public/fonts/` (sourced from `../devilsberg.com`). `base.css` declares `@font-face` for Lemon Milk at weights 300/500/700, Open Sans, and Streetag. `--font-body` is now Open Sans (was `system-ui`).

**Tokens & theme** — `base.css` `:root` holds the canonical brand tokens (the invented `--forest-green` was removed; `--sea-green` corrected to `#058C42`). `body` is now Onyx background with Ghost White text. The hub stylesheet (`resources/css/app.css`) was swept of non-brand fallback hex literals (generic grays/greens like `#6b7280`, `#c026d3`) so brand tokens are the single source of truth.

**Logo** — The white logomark (`public/logo/devilsberg-logo-2023-minimal-white.png`) renders in the dashboard shell header (`App.vue`, `.dashboard-shell__logo`).

**Testing** — `tests/Feature/BrandFoundationTest.php` (font files present, logo present, dark-first body, brand tokens, all `@font-face` weights, no non-brand hex literals) and a Vitest spec for the shell logo. These are file-content guards; visual correctness is human-reviewed.

## Brand Dark Components and Auth (2026-07-03)

> **Structure superseded** by *Dashboard CSS Architecture* (story 26): the per-view action
> buttons became one `.btn` system, the bespoke row/modal surfaces collapsed into shared
> primitives, and classes named here (e.g. `.story-row__status-select`) no longer exist.
> The brand treatment (dark surfaces, Blue Slate borders, Sea Green/Hot Fuchsia actions) still holds.

Second half of story 15 — re-themed the dashboard components onto dark surfaces and gave the auth flow a shared brand layout.

**Component re-theme** — In `app.css`, light surfaces (`#fff`, ghost-white cards) became `var(--onyx)`, borders became `var(--blue-slate)`, muted/secondary text became `var(--gray-mid)` (brand's on-dark text colour), and the modal overlay adopted the brand value `rgba(10, 10, 16, 0.9)`. Cards/rows are Onyx panels differentiated by Blue Slate borders.

**Form controls** — The form-control and action classes the Vue components referenced but that were never defined are now styled: `.field`/`.field__label`/`.field__input`, `.story-row__status-select`/`-cell`, the `.checklist__*` and per-view action buttons (`sprint-detail__approve`/`cancel`/`save`, `story-edit__save`/`delete`, …). Buttons follow the brand pattern (Blue Slate → Sea Green on hover; destructive actions use Hot Fuchsia).

**Auth flow** — `resources/views/auth/layout.blade.php` is a shared dark layout (loads the central stylesheet, `.auth-layout` + `.auth-card`, logo on the card). `login`, `two-factor-challenge`, and `two-factor-setup` were refactored from standalone HTML documents to `@extends('auth.layout')` using design-system classes. Fortify's view names, form fields, and post routes are unchanged.

**Testing** — `tests/Feature/Auth/AuthLayoutTest.php` (shared layout loads the stylesheet and wrapper; every auth view extends it and is no longer a standalone document; login and 2FA-setup render through it) and `tests/Feature/BrandComponentsTest.php` (referenced form-control classes are defined, no light surface literals remain, brand overlay value present).

**Key decisions**

- **Split into two sprints.** The redesign was shaped as a foundation sprint (fonts/tokens/theme) followed by a components-and-auth sprint, so the high-leverage dark flip shipped and got reviewed before the larger per-component pass.
- **Cards are Onyx-on-Onyx with Blue Slate borders.** Rather than inventing an elevated-surface token, panels sit on the body colour and are separated by borders — strictly on-palette. A lifted surface token remains an option if the flat look needs more depth.
- **Amber `paused` status dot (`#f59e0b`) kept.** The brand palette has no warning/amber colour, so the functional amber was retained for the paused state rather than forced onto an off-role brand token.

## Role Vocabulary Rename (2026-07-03)

Aligned the per-project pivot roles with the agile vocabulary the user stories use, so code and stories read the same language. Supersedes the role names in "Projects with Roles and Policy".

**Role mapping** — `project_user.role` values are now `product-owner | developer | stakeholder` (was `team | client`):

- `team → product-owner` — owns the backlog: authors/updates/deletes stories, creates/updates/deletes/approves sprints.
- `client → stakeholder` — their projects only; can view but not author stories or write sprints; submits requests (story 16 intake).
- `developer` *(new)* — executes work: can view stories/sprints and **update** a sprint (the same surface an agent uses via token abilities), but cannot create/delete/approve sprints or author the backlog. Currently no dedicated progress-only endpoint exists, so a developer is granted the general sprint `update`.

Global flags are orthogonal to the pivot role: `is_admin` (system superuser, bypasses per-project checks via `before()`). What you *do* is the pivot role; *how you log in* is the auth mechanism — a human session, or (for an agent) a scoped Sanctum token held by a human. (The `is_agent` flag mentioned here originally was removed in story 22; agents are tokens, not accounts.)

**Migration** — `2026_07_03_120000_rename_project_roles_to_agile_vocabulary.php` rewrites existing rows (`team → product-owner`, `client → stakeholder`) and is reversible. `developer` starts with no rows. The `create_project_user_table` column comment was updated to match.

**Policies** — `ProjectPolicy`, `UserStoryPolicy`, and `SprintPolicy` compare against `product-owner`; `SprintPolicy::update` additionally accepts `developer`. `CLAUDE.md`'s Roles line was updated.

**Testing** — `RoleRenameMigrationTest` (up/down rename on seeded legacy rows), `UserStoryPolicyTest` (product-owner writes; developer/stakeholder read-only), plus a `developer` case in `SprintPolicyTest`. Existing policy/controller tests were updated to the new role strings. Full suite green (103).

## Submission Intake (2026-07-05)

The hub's front door for non-owners. Previously feature requests and bug reports reached Erik over WhatsApp — unmanaged and easy to lose. Intake replaces that with a structured, per-project queue. The agile rule holds: **anyone can submit, only the product owner prioritises.** This sprint built the *capture* side; **triage** (promoting a submission into a backlog `UserStory`, declining with a reason) is a deliberately separate, later story and is **out of scope** here.

**Schema** (`submissions`)

`id`, `project_id` (FK, cascade), `user_id` (FK to the submitter, cascade), `type` (`feature`|`bug`), `title`, `body` (markdown text), `status` (default `new`), timestamps. No `promoted_story_id` and no `decline_reason` — both are triage-only, and there is deliberately **no one-to-one submission↔story link** (if triage adds linkage later it belongs in a many-to-many pivot, not a column here). `App\Models\SubmissionType` and `App\Models\SubmissionStatus` hold the string values as `final` constant classes (matching `UserStoryStatus`/`SprintStatus`); `SubmissionStatus` currently has only `new` — triage will add the rest.

**Policy** (`SubmissionPolicy`)

Mirrors the membership-helper pattern (`before()` admin bypass; role resolved from `project_user.role`). Deliberately permissive inbound — **`create` requires only project membership**, so any member (stakeholder, developer, product owner) may file a request; there is no "member who cannot submit" role. Reading is scoped: `view` returns true for the product owner (whole queue) or the submission's own author (everyone else). `update` requires the submission to still be `new` **and** the caller to be its author or the product owner — a non-`new` submission is read-only (the guard is in place and tested via a fabricated `promoted` row, though no endpoint reaches that state yet).

**API** (`/api/projects/{project:slug}/submissions`)

Explicit routes under `scopeBindings()` (like sprints) so `{submission}` binds by id **within** the parent project's `submissions()` relation — an id from another project won't resolve (404). `index` (product owner sees all, others see only their own; `?status=`/`?type=` filters), `show` (a submission the caller may not see is **404**, don't leak existence), `store` (stamps `user_id` + status `new`), `update`. **No custom actions and no destroy** — capture only. Non-visible projects 404 everywhere; a member editing another's submission gets 403. Responses carry a `can: {update}` block and `index` adds `meta.can_create`, so the SPA renders read-only vs editable from policy.

**Dashboard UI**

A new live **Requests** section on `ProjectDetail.vue` (added to the default section order `goals → stories → sprints → submissions`). `components/SubmissionForm.vue` is a modal used for both create and edit (a `submission` prop switches it to PATCH mode): feature/bug radio toggle, title, body, inline 422s, emits `saved`/`close`. `components/SubmissionList.vue` fetches the project's submissions, shows a "New request" button (gated on `meta.can_create`), lists each with a type badge/title/body/status, and offers inline **Edit** on rows whose `can.update` is true; a save prepends a new row or replaces an edited one in place. BEM blocks (`.submission-list`, `.submission-row`, `.submission-form`, `.badge--feature`/`--bug`) appended to `resources/css/app.css` on brand tokens — no new dependencies.

**Testing** — `Api/SubmissionControllerTest` (create, required-field + type-enum validation, permissive create incl. product owner, non-member 404, product-owner-sees-all vs stakeholder-sees-own, status/type filters, cross-user show 404, author/PO edit, cross-user edit 403, non-`new` read-only, `can` block). Vitest `SubmissionForm.spec.js` + `SubmissionList.spec.js`, and `ProjectDetail.spec.js` updated for the fourth section. Full suites green: PHP 118, Vue 48.

**Key decisions**

- **Permissive create over a submit gate.** Any member can submit; no role is a member-but-cannot-submit. Chosen over the plan's suggested 403 case to avoid a pre-emptive guardrail — trivially tightened later.
- **Capture only; schema carries no triage columns.** `promoted_story_id`/`decline_reason` were dropped (triage-only, and no 1:1 link). `SubmissionStatus` ships with just `new`; the read-only guard is already enforced for future states.
- **Same conventions as stories/sprints.** Scoped nested binding, `guardProjectVisible` 404, `present()` `can` block, string-constant status classes — nothing new invented.


## Dashboard Layout and Kind Removal (2026-07-05)

POC-stage shell and overview polish, plus removal of the rigid project `kind` enum across the whole stack.

**Shell layout** — `App.vue` moved the nav from a horizontal header bar to a **left sidebar** (`.dashboard-shell__sidebar`, an `<aside>`). The nav is styled to the dark brand (`.dashboard-shell__nav` / `__nav-link` / `__nav-heading` / `__nav-project`) rather than bare links, and lists the projects the user can see (fetched via `apiGet('/api/projects')`; a failed fetch just leaves the list empty). The standalone **Projects** menu link was removed — only **Overview** plus the per-project links remain. The `/projects` route/`Projects.vue` stay registered. The shell logo grew from 32px to **48px** height.

**Cards** — The shared `.card` class gained a **raised surface**: a Blue-Slate-tinted background (`rgba(88, 111, 124, 0.12)`) over Onyx and **no border**, so panels read as lifted rather than flush. This introduces the elevated-surface treatment the Brand Dark sprints had deferred (they used Onyx-on-Onyx + borders). Overview's cards use `.card`; the old `.project-card` block was deleted.

**`kind` removed across the stack** — The `brand`/`agentic`/`oss`/`internal` enum was too rigid for real clients and wasn't POC work, so it was removed entirely (not replaced): flat alphabetical Overview list (`KIND_ORDER`/`KIND_LABELS`/`groups` gone from `Overview.vue`), the `kind` badge dropped from `Overview.vue` + `ProjectDetail.vue` with the dead `badge--brand/agentic/oss/internal` CSS deleted, `kind` validation removed from `StoreProjectRequest`/`UpdateProjectRequest`, and `kind` stripped from `Project` fillable, the `create_projects_table` migration, `ProjectFactory`, and `ProjectSeeder`. Flexible, client-defined categorisation is a future story. (This is the change already cross-referenced from the Projects and Overview sections above.)

**Testing** — `Overview.spec.js` (flat-list render), `ProjectDetail.spec.js` (badge gone), `ProjectControllerTest` (create/update without `kind`), and `BrandComponentsTest::test_kind_badge_css_is_gone`. Suites green.

**Key decisions**

- **Field removed, not replaced.** No categorisation model swapped in — POC keeps it simple; client-defined categories are deferred.
- **Raised `.card` surface introduced here.** The subtle Blue-Slate lift over Onyx is the depth treatment the brand-dark work left as an open option.
- **Migration edited in place, not a drop-column migration.** POC allows it; syncing the dev DB (`migrate:fresh` + reseed) is Erik's to run — no migration was executed by the sprint.

## Unit-Test the Domain Layer (2026-07-07)

Story 23. The suite had been almost entirely feature/HTTP tests — `tests/Unit/`
held only a `.gitkeep`, so domain rules were exercised only indirectly and along
the paths the HTTP tests happened to walk. This sprint added a real, fast,
isolated unit layer that pins those rules at their source and deliberately
pushes past the happy path. **No product behaviour changed** — no production
defect surfaced; the only bugs found were in the new tests themselves.

**What was built** — 14 files under `tests/Unit/` (mirroring `app/`), 104 tests:

- `Models/{SprintStatus,SubmissionStatus,SubmissionType,UserStoryStatus}Test` —
  value-set membership; `SprintStatus::agentAssignable()` excludes `approved`;
  and the one real state machine, `UserStoryStatus::canTransition`, tested
  exhaustively (every legal edge, every no-op, a larger set of illegal ones, and
  both sides of the `reopen` branch — illegal cases outnumber legal).
- `Http/Middleware/EnsureTokenAbilityTest` — the `project:<slug>:<resource>:<action>`
  matching logic in isolation (no HTTP kernel, no DB): exact match, `*`, 401 vs
  403, read≠write, wrong slug, null binding, case sensitivity, non-`project:`
  templates.
- `Policies/{Project,Sprint,Submission,UserStory}PolicyTest` — decision logic
  with the negatives feature tests skip: no-role, wrong-role, cross-project
  subject, a user with **different roles on two projects**, admin bypass, and the
  human-only approval gate (token vs session).
- `Models/{Sprint,Project,Submission,User}Test` (pure casts/helpers) +
  `Models/RelationshipsTest` (relations, `scopeVisibleTo`, `belongsToProject`).

**The story diverged from the code — tests target the real API.** The story
assumed native PHP enums with `from()`/`tryFrom()`, enum-cast columns, slug
generation, and a standalone ability parser. None exist: statuses are `final`
const classes; status columns store plain strings (no enum cast); slugs are
fillable strings (no generation); and ability matching lives inside
`EnsureTokenAbility` (private `resolve()`), not a separate class. The
non-applicable sub-criteria were dropped rather than backed by invented
production code.

**Pure vs DB split (a hard rule the sprint reinforced).** Status classes, the
ability-matching test, and pure model cast/helper tests use **no**
`RefreshDatabase` (9 files); only the four policy tests and `RelationshipsTest`
do (5 files). The trap that caught us: a "pure" test that calls
`factory()->make()` is **not** DB-free — the factory persists its `belongsTo`
defaults (project/user) to supply foreign keys, and in a class without
`RefreshDatabase` those rows commit and leak into later tests (a stray
`SubmissionTest` leaked exactly 3 projects, breaking 3 count-based feature
tests). Rule: **a test class either owns its DB state via `RefreshDatabase`, or
it must not write to the DB at all** — build pure models with `new Model([...])`,
never a factory.

**Policy resolution gotcha.** `$user->can('create', $project)` picks the policy
from the argument's type, so passing a `Project` routes to
`ProjectPolicy::create`. To unit-test `Sprint`/`UserStory`/`Submission`
`create` (which take a `Project` arg) use the array form
`can('create', [Sprint::class, $project])`.

**Overlap, kept intentionally.** `EnsureTokenAbilityTest` (unit) overlaps the
existing feature `tests/Feature/Api/TokenAbilityMiddlewareTest`; both are kept —
the unit version is finer and adversarial, the feature version proves the
end-to-end wiring. End-to-end access-control enforcement is the sibling story
`24-access-control-seam-tests`.

**PHPUnit note.** Data providers use the `#[DataProvider('name')]` attribute
(the older `@dataProvider` docblock is not honoured by this PHPUnit version).

**Testing** — new Unit suite 104 passing; full `php artisan test` green at 268.

## Agent Authorization: Owner Role + Project Scope (2026-07-08)

Story 25, delivered as two sprints. This **replaces** the token-ability model
described in *Agent API Auth with Sanctum* and *Agent API Surface and Auth
Separation* above — read this section as the current truth for how the agent
surface authorizes. The strict token-vs-session separation (`authvia`) is
unchanged; only the *scoping/authorization* model changed.

**The model.** A token is **authentication plus a project scope** — never a
privilege grant. Two independent things must both hold for an agent request to
succeed:

1. **Project in scope.** A token carries one `project:<slug>` entry per project
   its issuer selected (a subset of the projects that human belongs to). A
   request to a project outside the scope → `403`, even if the owner is a member.
   **There is no wildcard** — the `*` ability is abolished.
2. **Owner's live role permits it.** *What* the agent may do on an in-scope
   project is decided per request by the token owner's current role, through the
   **same policies the human dashboard uses**. An agent can never exceed its
   owner, and role changes take effect immediately with no reissue (lose the role
   → the token loses the project). Effective access = *(token's project scope) ∩
   (owner's live role)*.

**Sprint 1 — the agent surface authorizes as the owner.** The three agent
controllers (`Api\Agent\{UserStory,Sprint,Submission}Controller`) previously ran
**no** authorization (they trusted the ability middleware). They now mirror the
human controllers: a `guardProjectVisible()` (owner `view` policy → `404` for a
non-member, don't leak) plus `$this->authorize()` on every write, with the token
owner as the actor. So a developer-owned agent cannot author the backlog, a
stakeholder-owned agent is read-only, and revoking/downgrading the owner's role
neuters or narrows the live token. Submission `index` gained the human queue
scoping (product-owner sees all, others only their own). Added
`SubmissionPolicy::delete` (product-owner) to gate the agent-only hard-delete,
which has no human-surface equivalent. Status convention: `404` when the owner
can't reach the project, `403` when the in-project role forbids the action.

**Sprint 2 — collapse the token to a project scope.** With the owner's role now
doing the real authorization, the fine-grained abilities were redundant and were
removed:

- **Token abilities** are now pure project scopes: `["project:<slug>", ...]`. No
  `resource:action`, no `*`.
- **`EnsureTokenAbility` → `EnsureProjectScope`** (alias `ability` → `project.scope`).
  It only checks the URL's `{project}` slug is named in the token; it takes no
  template argument and has no wildcard branch. Applied **once** to the
  `projects/{project:slug}` agent group — the per-route `ability:...` middleware
  is gone.
- **`agent:token`** rewritten: `--project=<slug>` (repeatable) or `--all` (the
  owner's current memberships; every project for an admin). It refuses a project
  the owner has no role on (admins reach all), refuses `*`, and requires at least
  one project — minting nothing on any violation. The old `--ability` /
  default-`*` behaviour is removed.
- **Human-only actions** stay off the surface by construction — there is no agent
  approve route (approval is session-only).

**Key decisions.**

- **Wildcard abolished.** `*` never grants access anywhere on the agent surface;
  admin reach comes from the *owner* being an admin at request time (their
  policies' `before()`), not from a token wildcard.
- **Agent ≤ owner, always.** The token narrows *which* projects; the owner's live
  role decides *what* — so an agent is never more privileged than its human, and
  loses power the moment the human does.
- **`--all` is an explicit enumeration** of current memberships captured at issue
  time, not a live marker — a project the owner joins later needs a new token.
- **Admin issuers** may scope a token to any project (they reach them all);
  non-admins only to their own memberships.

**Testing.** `tests/Feature/Api/Agent/OwnerAuthorizationTest` (role governs every
verb; 404 vs 403; revocation/downgrade propagate), `ProjectScopeTest` (out-of-
scope project refused even for a member; multi-project tokens), the rewritten
`Feature/Auth/AgentCommandsTest` (`--project`/`--all`, owner-reach + wildcard
rejection), and the unit `EnsureProjectScopeTest`. The old `EnsureTokenAbility`
middleware and its two tests (`Unit/.../EnsureTokenAbilityTest`,
`Feature/Api/TokenAbilityMiddlewareTest`) were deleted; every agent test now
mints `project:<slug>` scope tokens. `docs/agent-api.md` rewritten to match. Full
`php artisan test` green at 272.

**Still pending.** Story `24-access-control-seam-tests` will lock this model
end-to-end (cross-project human writes, role isolation, scoped bindings) now that
the agent authorization model is finalized.

## Dashboard CSS Architecture (2026-07-16)

Story 26. **Replaces the CSS structure described in *Brand Dark Foundation* and
*Brand Dark Components and Auth*** — read this section as the current truth for how
the dashboard is styled. The brand *values* (dark-first Onyx/Ghost White, the
palette, the fonts) are unchanged; only the file organisation and class system changed.

**The problem.** `resources/css/app.css` had grown to a 993-line monolith of bespoke,
near-duplicate rules (four separate list-row surfaces, two identical modal overlays,
per-view headings), and it imported the public marketing site's `layout.css` +
`components.css` wholesale for just three button classes. Reusing the marketing
`.card`/`.card__title` names for the dark dashboard made them inherit the marketing
theme's white-card rules (white border, near-black title), which had been papered over
with counter-overrides. A single visual change meant hunting many rules.

**The structure now** — a flat set of one-file-per-concern partials in `resources/css/`,
mirroring the CREW-CRAFT planner (`crew-craft-code/planner/src/assets/`). `app.css` is
the import manifest plus the global app shell; nothing else lives there. The marketing
`devilsberg/` copy is **deleted and no longer imported** — the dashboard is self-contained.

- `base.css` — **the only place raw values live.** `:root` holds the brand palette + a
  semantic token layer (`--surface`, `--surface-hover`, `--surface-solid`, `--surface-input`,
  `--overlay`, `--ink`, `--muted`, `--border`, `--danger`, `--success`, `--warning`,
  `--radius`, `--radius-sm`, `--radius-pill`, `--shadow-*`), plus `@font-face`, reset,
  typography. **Change one token → every consumer restyles.**
- Primitives, one partial each, defined once and reused everywhere: `buttons.css`
  (`.btn` + `--primary/--danger`, replacing both the marketing `.btn` and the
  old per-view action buttons; uses `--success` — the old `.btn` referenced the undefined
  `--forest-green`), `cards.css` (`.card` + `.card--link`), `rows.css` (`.row` +
  `--grid/--stack/--confirm`, the one list-row surface), `modals.css` (`.modal-overlay`
  + `.modal`), `badges.css`, `forms.css` (`.field*`, `.form__actions`).
- View partials hold only view-specific layout composing the primitives: `overview.css`,
  `project-detail.css`, `stories.css`, `sprints.css`, `submissions.css`, `auth.css`.
- `mobile.css` — responsive overrides, imported last.

**Convention.** Elements use the bare primitive class by default; a semantic class or
modifier is added only when that element needs something specific (e.g. `.checklist__add`
carries a layout tweak; `.project-detail__section` carries only a stacking gap over the
shared `.card`). No component re-declares a surface a primitive already provides.

**Button rules (amended 2026-07-17).** Buttons have **no borders and a single solid
background** — no transparent or outlined variants. `.btn--outline` (transparent, 1px
border, green border on hover) was therefore deleted and its 11 usages fell back to bare
`.btn`; `.btn--danger` became a solid `--danger` fill. Hover is **one rule for every
variant**: `.btn:hover { filter: brightness(1.15) }`, brightening whatever colour the
button already carries. The old `.btn:hover { background: var(--success) }` was wrong —
it turned every neutral button (Cancel, Log out, Retry) green on hover, i.e. disguised it
as the primary action. The per-modifier hover rules were dropped as redundant once
brightness applied to all.

**Action rows.** `.form__actions` (four forms) was an unstyled div; it is now a
right-aligned flex row with `gap: 0`, so a Cancel/submit pair touches and reads as one
segmented control. The inner corners are squared via `:first-child`/`:last-child` while
the outer corners keep `--radius`; a `:not(:only-child)` guard leaves single-button rows
fully rounded.

**Test decoupling.** The Vitest specs previously located elements by styling class
(`.story-row`, `.sprint-detail__approve`, …). Because the reorg collapses those classes,
the specs were re-pointed to Vue-idiomatic handles — `emitted()`, `findComponent`,
`[role="status"]`, and button-by-visible-label — so styling and tests are no longer
coupled. Assertions themselves are unchanged.

**Guard tests** (`BrandComponentsTest`, `BrandFoundationTest`) now concatenate all
`resources/css/*.css` partials (rather than reading only `app.css`) and read
`css/base.css`; the required-class list is the generic primitives. `AuthLayoutTest` is
unchanged (`app.css` entry + `.auth-layout` intact).

**Project detail layout.** The per-project page is a full-width masthead (project name in
Lemon Milk, a status·repo readout, description, hairline divider) above a two-column
section board. The `goals/stories/sprints/requests` cards flow into two balanced columns
via CSS multicol (`columns: 2` on `.project-detail__sections`, `break-inside: avoid` on
each `.card`) — chosen over a grid because it packs the very uneven card heights and
**preserves the config-driven source order** the section-ordering test asserts. Collapses
to one column ≤64rem.

**Testing.** Full suite green — `php artisan test` 272, `npm run test:vue` 50. Vite build
succeeds. The change-once property and file structure are guarded by the two brand tests;
visual/render correctness remains human-reviewed (jsdom applies no CSS).


## Project Page Reorganisation (2026-07-17)

Replaced the project detail page's incidental multicol flow with a deliberate layout: requests
left, the work (user stories, sprints) right, project framing in the header.

**Layout.** `.project-detail__sections` is now a `grid-template-columns: 1fr 1fr` split, stacking
to one column under 60rem with requests first. Each column is a flex stack of `.card` sections.
The old `columns: 2` multicol packed uneven card heights better, but placement was whatever the
column packer decided — the point of this sprint is that placement carries meaning.

**`dashboard_sections` removed.** `project.config.dashboard_sections` is no longer read; the
`DEFAULT_SECTIONS` / `SECTION_META` / `sections` computed machinery is gone and the four areas are
rendered explicitly. This reverses the story 08 decision recorded above under "Config-driven
sections", which justified the config as the thing that would keep stories 09/11/14 cheap. It
never paid off — the section bodies became hardcoded component mounts anyway, so the config only
ever reordered a fixed set. A fixed left/right layout and per-project ordering are contradictory;
the layout won. The `project.config` JSON column stays and no migration was needed — stale
`dashboard_sections` keys are simply inert.

**Goals in the header.** Goals & priorities moved out of the section columns into the masthead,
where they read as framing rather than as another list. This superseded story 14's original
placement criterion, which specified a column section — 14's data model, API, and permission
criteria were unaffected. **Story 14 (2026-07-17) filled the placeholder with real data:** the
masthead carries a compact, bounded framing readout opposite the project name (`.project-detail__framing`),
showing goals if present else priorities. It is deliberately bounded — a fixed max-width plus a
two-line clamp mean long prose truncates rather than stretching the header, and the empty state
fills the same slot so a project with a paragraph and one with none produce the same header height
(CSS correctness verified in the browser, not jsdom). Clicking it opens `GoalsModal.vue` on the
shared `.modal-overlay`/`.modal` shell — editable for a product owner (PATCHes both fields), read-only
for everyone else, gated by the resource's `can.update`. `GoalsModal.spec.js` covers the save path
and the read-only branch (JS only).

**Status dot carries status alone.** The status word is gone from the header for all three
statuses. The dot moved into the title row after the project name and now carries `role="img"`,
`aria-label`, and `title`, since with the label gone it is the only status indicator and must name
itself. The `active | paused | archived` enum and its API representation are unchanged — this was
presentation only. The `.project-detail__repo::before` hairline separator went too: it divided the
repo link from the status label that no longer exists.

**Modals.** The story and submission overlays were trapped inside their own column: a multicol
fragmentation context constrains `position: fixed` descendants, so the already-correct
`inset: 0` overlay could not reach the viewport. Deleting the multicol removes the cause — no
component or CSS change to the modals themselves. Considered and rejected: `<Teleport to="body">`,
which fixes the symptom by moving the overlay out of the subtree but was unnecessary once the
fragmentation context was gone.

**Testing.** `ProjectDetail.spec.js` covers the JavaScript: the fetch/render path and the 404
no-access branch. Tests asserting column placement, header contents, and the absence of the status
word and back link were written and then deleted — with the template static, they restated markup
without exercising logic. Layout and CSS correctness is verified in the browser, not in jsdom.
Suite green: `npm run test:vue` 48.

**Key decisions**

- **Fixed layout beats per-project config.** Deliberate placement is the feature; `dashboard_sections` was optionality nobody used.
- **The goals placeholder ships early.** Visible dead space in the masthead until story 14 lands, accepted so 14 only fills a slot that already exists.
- **Equal halves despite uneven load.** The right column carries two sections to the left's one and will run longer — the very thing multicol smoothed. Revisit if it reads badly with real data.
