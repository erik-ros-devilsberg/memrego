# System Documentation

What the hub is and how it works — current state, organised by topic. Read this to
understand the system without reading all the code. Keep it tight: describe how things
work *now* and the non-obvious decisions; when a sprint reverses an earlier one, edit the
relevant section rather than appending history. The agent keeps it current as it builds each work package.

## Stack and shape

- Latest-stable **Laravel** on **MariaDB**, repo root. No Tailwind, no Redis. **Reverb** is the websocket
  server for live updates (see "Live updates").
- Tests run against the MariaDB `memrego_test` database (`phpunit.xml`), not SQLite —
  so DB-level behaviour (foreign keys, `ON DELETE SET NULL`) is exercised as it ships.
- **Larastan** (`phpstan.neon`, level 8, no baseline) checks `app`, `database` and `routes`, not `tests`.
  Model `@property` tags carry what it cannot read: owners behind a non-nullable foreign key, counted
  columns, the membership pivot. They are not checked at runtime, so keep them true to the migrations.
- One **Vue 3 SPA** (Vue Router, `createWebHistory('/')`) is the **whole UI**, sign-in included,
  built by Vite. No SSR, **no Blade**: there is no `resources/views`, and `config/view.php` sets
  `paths` to `[]` so `artisan optimize` (view:cache) does not fail on deploy. Public registration
  is disabled.
- `SpaController` serves one HTML entry for every UI GET (`/{path}` except `api/`, `sanctum/`, `up`,
  and any path ending in a file extension: a static file the web server did not serve 404s instead of
  getting the page, since an icon answered with HTML shows no icon): the Vite asset tags (Laravel's `Vite`
  helper, so dev HMR and the built manifest both work), the favicon, the PWA tags (see "Install as an
  app"), an empty `#app`, **no user data** but the installation's brand (see "The installation") and the
  signed-in person's colour mode and theme on `<html data-colour-mode data-theme>` (with a matching
  `theme-color`, the theme's page colour in that mode; `light` and `original` for a visitor), so a page never
  flashes the wrong look while the SPA loads, and `Cache-Control: no-store` so the browser never shows a stored copy
  (back/forward, a restored tab). `/login`, `/two-factor-challenge`, `/forgot-password` and
  `/reset-password/{token}` are named routes on it, because Laravel's redirects and the reset email
  resolve those names. Old `/dashboard/...` links redirect to `/...` (leading slashes and backslashes stripped, so never off-host).
- The public marketing site is a separate repo — not coupled here.

## Install as an app (PWA)

The dashboard is an installable Progressive Web App; it is **online-only**, with no offline data.

- `public/manifest.webmanifest`: name and short name Memrego, `start_url`/`scope`/`id` `/`, standalone,
  theme and background `#fbfbfa` (the page colour). Icons in `public/icons/`: 192 and 512 (the
  transparent-cornered mark, `any`), a 512 `maskable` and a 180 `apple-touch-icon` on opaque white (a
  maskable icon is cropped to the platform's shape and iOS fills transparency with black). The shell
  links the manifest and carries `theme-color` (kept equal to the manifest's, pinned by
  `SpaShellTest`), `mobile-web-app-capable`, `apple-mobile-web-app-capable` and
  `apple-mobile-web-app-title`.
- `public/sw.js` is hand-written and **deliberately minimal**. It answers page navigations only:
  navigation preload or the network, and `/offline.html` only when that fails. Build assets, API,
  Sanctum, auth and writes never reach it, so it caches no app code and nothing signed-in; repeat loads
  are fast through ordinary HTTP caching of the hashed `/build` files. Its one cache
  (`memrego-offline-vN`) holds only `offline.html`, which inlines its styles and logo (a data URI)
  because nothing else is answered offline. Activate deletes older `memrego-` caches and nothing else.
- **Why minimal:** a cache-first worker that also caches the shell (as in coevta) needs a cache-name
  bump on every deploy, or installed apps keep the old bundle. Here the shell stays `no-store` and
  points at the current hashed build, so a deploy needs nothing. Bump `CACHE` only when `offline.html`
  or the precache list changes; `addAll` is atomic, so a missing file means no install.
- `shared/pwa.js` registers `/sw.js` (scope `/`) after the page `load`, in production builds only
  (`import.meta.env.PROD`): the Vite dev server and tests never meet a worker. No support or a failed
  registration is silent: it costs installability and the offline page, not the app.
- **Kill switch:** to remove the worker from every browser, ship an `sw.js` that calls
  `self.registration.unregister()` on activate.
- Tests: `PwaManifestTest` (manifest and icon files), `sw.spec.js` (runs `public/sw.js` against a fake
  worker scope), `pwa.spec.js` (registration). Installability and the offline page were checked in
  headless Chromium against a build (`Page.getInstallabilityErrors` empty).

## Human auth

Built on **`laravel/fortify`** (no Inertia/Livewire/Jetstream). Email + password, with
**optional** TOTP 2FA and self-service password reset.

- **Headless Fortify** (`fortify.views` false): it registers only its POST/JSON endpoints; every
  auth screen is an SPA route in `modules/auth`. JSON answers: login `{two_factor: bool}` (true =
  challenge next, nobody signed in yet), challenge and logout 204, failures 422 on the field, throttled
  429 (5/min per email+IP, and per pending login for the challenge).
- `php artisan make:admin {email} {--password=} {--name=} {--accept-licence}` creates an admin; nothing accepts a
  sign-up. It first asks to accept the DBADB licence (see "The DBADB licence").
- `users` carries the Fortify 2FA columns plus an `is_admin` boolean (the global super-user flag).
- **One person is one user, whatever the case of their address.** Every write path stores the email
  lowercased, explicitly where it writes (member invite, `make:admin`, the Fortify create and profile
  actions; `agent:token` looks up lowercased), and the `users` collation is case-insensitive, so the
  unique index refuses a second user differing only in case and an invite in other capitals finds the
  existing user. Sign-in lowercases too (`fortify.lowercase_usernames`). Older mixed-case addresses are
  lowercased by the `lowercase_user_emails` migration.
- **Remember me is opt-in.** The sign-in form's "Remember me" checkbox (off by default) sends
  `remember`; the remember-me cookie then lasts `auth.guards.web.remember` (env `REMEMBER_DAYS`, default
  30 days). Without it you are signed out when the session ends (`SESSION_LIFETIME` idle minutes either
  way). `SpaController` asks the web guard for its user on every page load, which logs a remembered
  visitor back in from the cookie; without that the SPA's first API call after an expired session would
  get 401, because the API request alone does not restore the session.
- **2FA is optional**, never forced (no enrolment middleware). The SPA's `/two-factor/setup` uses
  Fortify's endpoints: enable (fresh secret + 8 recovery codes, not yet in force), QR SVG, secret,
  recovery codes, then confirm with a TOTP. `whoami` reports `two_factor`; the account menu offers setup
  while it is off. The challenge and single-use recovery codes are Fortify's.
- **Managing 2FA needs a recent password** (`fortify` `confirmPassword` on): every 2FA management route
  (enable, confirm, QR, secret, recovery codes and their regeneration, disable) runs `password.confirm`
  and answers **423** until `POST /user/confirm-password {password}` (201; 422 on a wrong one) sets
  `auth.password_confirmed_at` in the session, good for `auth.password_timeout` (env
  `AUTH_PASSWORD_TIMEOUT`, 3 hours). Signing in does not count as a confirmation. The setup screen
  catches the 423, asks for the password, then starts. A stolen cookie alone cannot read or switch off 2FA.
- **One password policy**: `Password::defaults()` in `AppServiceProvider`, a minimum of 8 and nothing
  else (no breach-list or other external check, by choice). Every place that sets a password uses
  `Password::default()`: Fortify's reset and change (`PasswordValidationRules`), `make:admin`. An invitee
  sets theirs through the reset link, so the same rule applies.
- **Change password**: Fortify's `updatePasswords` feature, `PUT /user/password {current_password,
  password, password_confirmation}` (`UpdateUserPassword`; 422 on the field, `current_password` when it is
  wrong). The SPA's `/password` screen (`ChangePassword.vue`, auth store `changePassword`), linked from the
  account menu; you stay signed in.
- **Password reset**: Fortify's JSON endpoints behind the SPA's forgot/reset screens; the emailed link
  is `/reset-password/{token}?email=`. `PasswordResetLinkGenericResponse` answers an unknown address
  with **exactly** Fortify's success JSON (`{message}`), so the answer never tells whether an account
  exists. A reset only rehashes the password — 2FA survives.
- **Gotcha:** store the 2FA secret with `Crypt::encrypt` (serialised), not `encryptString` —
  Fortify reads it back with `decrypt()`, and a mismatch throws `unserialize()` at the challenge.

## SPA session auth and CSRF

Two auth modes coexist on one Sanctum install. Humans use **Sanctum SPA cookie/session** mode;
agents use bearer tokens (below). Rationale and env config live in `CLAUDE.md`.

- `bootstrap/app.php` `statefulApi()`; `config/cors.php` `supports_credentials`; stateful domains,
  `SESSION_DOMAIN`, same-site config via env.
- The SPA's write path primes CSRF via `GET /sanctum/csrf-cookie`, reads `XSRF-TOKEN` with a ~3-line
  inline helper (**no cookie library**), echoes it as `X-XSRF-TOKEN`, and uses `credentials: 'include'`.
- **Deploy caveat:** the cross-subdomain cookie/CORS path can't be fully exercised on one local
  origin — verify against real subdomains before deploy.

## Agent auth: token = authentication + project scope

An agent is **not an account**. It is a Sanctum personal access token issued to a human; the agent
acts *as that human*, and a token is authentication plus a project scope — never a privilege grant.

- **`agent:token {email} --project=<slug> (repeatable) | --all`** mints a token for one or more
  projects. The scope is **one `agent_token_projects(token_id, project_id, human_sends_to_review)` row per
  project** (`AgentTokenProject`), read and written only through `App\Support\TokenScope`; the rows go with the token or the
  project (cascade), and Sanctum's `abilities` stay empty and grant nothing. It refuses a project the owner has no role on
  (admins reach all), requires at least one project, and mints nothing on any violation. `--all`
  enumerates the owner's memberships at issue time (not a live marker). The dashboard's account
  page mints one for the projects its owner picks (see the tokens API); both produce the same scope. The id, not
  the slug: a rename keeps every token working, and a project that later takes an old slug is not
  reached. Agent `whoami` returns `projects`, their current slugs (and `abilities` as `project:<id>`, for
  older clients).
- **Lifetime and prefix.** Every agent token is minted through `App\Support\AgentToken::mint` (dashboard,
  `agent:token`, seeders) and expires **one year** after minting (Sanctum `expires_at`; an expired token
  is a 401). There is no choice of lifetime and no rotate action: mint a new one, revoke the old. The
  plaintext carries the `memrego_` prefix (`sanctum.token_prefix`, env `SANCTUM_TOKEN_PREFIX`) so secret
  scanners can spot a leaked one.
- **Rate limit.** The whole `/api/agent/v1` group runs `throttle:agent`: per token and project,
  `sanctum.agent_rate_limit` requests a minute (env `AGENT_RATE_LIMIT`, default 120), then 429. A busy project
  does not slow the token's other projects, nor a runaway token its human's other tokens. Calls without a
  project the token is on (`whoami`, a made-up slug) share one budget per token.
- **Effective access = (token's project scope) ∩ (owner's live role).** Two things must hold per
  request: the URL's project is named in the token (else 403), and the owner's current role permits
  the action through the **same policies the human dashboard uses**. An agent can never exceed its
  owner; role changes take effect immediately with no reissue. **There is no wildcard.**
- **`authvia` mechanism separation.** `EnsureAuthMechanism` runs after `auth:sanctum`:
  `authvia:session` rejects tokens (403), `authvia:token` rejects sessions (403). The human API is
  session-only; tokens live exclusively under `/api/agent/v1/*`. Mismatch is always 403, never 401.
- **`EnsureProjectScope`** (alias `project.scope`) is applied once to the `agent/projects/{project:slug}`
  group and only checks the project's id is in the token — no per-route ability middleware, no wildcard branch.
- **Human-only actions** (sprint approve and close, story accept) have no agent route by construction.
- **Human sends to review** (`agent_token_projects.human_sends_to_review`, per token per project, on by
  default): while on, that token may not move that project's sprints into or out of `review` (422 on `status`, checked in
  `UpdateSprintRequest::after()`); the agent reports its work done and a human developer sends the
  sprint to review. Only the token's owner changes it (dashboard account page); `whoami` lists the
  projects where it is on in `human_sends_to_review_on`; its single `human_sends_to_review` flag is for older
  hub plugins and is on when it is on for any project.

## Limits

Abuse limits live in `config/limits.php` (env-tunable); the agent API's rate per token and project is in
`sanctum.php` (above). Named limiters are defined in `AppServiceProvider`; past a limit the answer is 429.

- **Human API** (`throttle:api`): the whole session group and the public logo route. Per user while
  signed in, per IP otherwise; `limits.api_per_minute` (env `API_RATE_LIMIT`, default 300). Generous on
  purpose: the dashboard fires a burst of loads after sign-in.
- **Mail** (`throttle:mail`): password-reset links (`POST /forgot-password`) and member invites, an
  hour, per sender (user, or IP while signed out; `limits.mail_per_sender_per_hour`, env
  `MAIL_RATE_LIMIT_SENDER`, 20) and per lower-cased target address (`limits.mail_per_address_per_hour`,
  env `MAIL_RATE_LIMIT_ADDRESS`, 5). Fortify has no limiter setting for the reset-link route, so
  `routes/web.php` redefines it (same URI, name and controller) with the limiter; the later definition
  wins. A 429 says nothing about whether the address has an account.
- **Uploads** (`throttle:uploads`): request images on both surfaces and the installation logo, per user,
  **one budget** across the dashboard and the user's agent tokens (`limits.uploads_per_hour`, env
  `UPLOAD_RATE_LIMIT`, 60). On the human surface it stacks with `throttle:api` (separate counters).
- **Image size** (`limits.image_max_mb`, env `IMAGE_MAX_MB`, default 3): the file cap on request images
  and the logo (`StoreSubmissionImageRequest`, `StoreInstallationLogoRequest`; the 422 names the size).
  The installation payload carries it as `uploads.image_max_mb` (shell and `GET /api/installation`), and
  the installation store's `imageMaxMb` is what the SPA checks and shows before sending.
- **Image pixels** (`limits.image_max_megapixels`, env `IMAGE_MAX_MEGAPIXELS`, default 40):
  `WebpEncoder::encode($bytes, $maxMegapixels)` reads the declared size with `getimagesizefromstring`
  and throws `ImageTooLarge` before GD decodes anything; the callers turn it into a 422 on the field
  ("at most N megapixels"). A small file can declare a canvas that takes gigabytes to decode.

## Security headers

`App\Http\Middleware\SecurityHeaders`, **global** (`bootstrap/app.php` `append`), so the shell, the API,
Fortify and error answers all carry them:

- **CSP**: `default-src 'self'`; `script-src 'self'` (no inline, no eval: the shell's one inline block is
  JSON data, which CSP does not run); `style-src 'self' 'unsafe-inline'` (the brand `<style>` is written
  at runtime by the installation store); `img-src 'self' data: blob:` (image previews); `connect-src
  'self'` plus Reverb's websocket (`ws(s)://host:port` from `broadcasting.connections.reverb.options`);
  `object-src 'none'`, `base-uri`/`form-action 'self'`, `frame-ancestors 'none'`.
- **Vite dev server**: in `local` only, while it runs hot (`public/hot`), its origin (and its `ws://`) is
  added to the script, style, img, font and connect sources, so HMR works. Never in any other env.
- `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy:
  strict-origin-when-cross-origin`, and `Strict-Transport-Security: max-age=31536000; includeSubDomains`
  on https requests only.
- **Gotcha:** a new third-party origin (a CDN, an external image) is blocked until it is added here.
  `public/offline.html` is served by the web server, not Laravel, so it carries none of these.

**Production settings.** `.env.production.example` holds safe values (`APP_DEBUG=false`,
`LOG_LEVEL=warning`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, https URLs and Reverb on 443).
`App\Support\ProductionSafety::check()`, first thing in `AppServiceProvider::boot`, throws in
`production` when `APP_DEBUG` is on or `session.secure` is not `true`, naming what to fix: the app (and
artisan) refuse to run rather than run unsafe. Other environments are not checked.

## Audit trail

Security actions leave a trace in **`audit_events`** (`App\Models\AuditEvent`): `actor_id?`, `actor_kind`
(`session`, `token` or `console`), `token_id?`, `action` (`noun.verb`, e.g. `token.minted`),
`subject_type` (snake class basename) and `subject_id`, `project_id?`, `details` json, `created_at`.

- **Append-only.** The model's `save()` on an existing row and `delete()` throw `LogicException`; there is
  no update or delete route. No foreign keys on purpose: the trail outlives the user, token or project it
  names (deleting a user is itself an event), so an `actor_id` may point at nobody.
- **Written explicitly** by `App\Support\Audit::record($request, $action, $subject, $details, $projectId)`
  where each action happens, never by an observer. The request says who and through what (a Sanctum
  `PersonalAccessToken` means `token`, else `session`); `null` means the console (artisan).
- **Details hold no secrets** and no personal data the action removes (a deleted user's event keeps only
  the id).
- **What is recorded** (actions, subject, details; `project_id` where there is one):
  - `token.minted` (token; `name`, `owner_id`, and `projects`) in
    `TokenController::store` and `IssueAgentToken`; `token.project_added` and `token.project_removed`
    (token; `name`, `owner_id`) in `ProjectTokenController`; `token.revoked` (token; `name`, `owner_id`) and
    `token.renamed` (token; `from`, `to`, `owner_id`) in `TokenController`.
  - `member.added` (user; `role`, `new_account`), `member.role_changed` (`from`, `to`),
    `member.removed` (`role`) in `ProjectMemberController`.
  - `user.deleted` (user; `tokens_revoked`) in `UserController::destroy`, inside its transaction.
  - `license.entered`, `license.removed` (installation; `expires_on`, never the code).

## Data model and the policy pattern

Every resource copies one canonical pattern. Projects are the central entity; user stories,
sprints, and submissions hang off a project.

**The policy pattern:**
- `Policy::before()` returns true for `is_admin` (short-circuits everything), after the archived guard.
- **An archived project is read only** (`Project::isArchived()`), admins included. Two guards, one rule:
  every project-scoped policy (project, story, sprint, work package, request, roadmap and the five comment
  policies) calls `GuardsArchivedProjects::writesToArchived()` first in `before()`: any ability but the reads
  (`view*`) and `reactivate` is refused when any argument belongs to an archived project (it finds the
  project behind a story, work package, comment, a move's target…). That turns every row's `can` block
  false. The route side is the `project.writable` middleware on both surfaces: every non-GET route
  under a project is a 403 on an archived one, so a route that checks no write policy (comments, votes,
  images) cannot slip through. A non-member never reaches it: `project.visible` runs first (no leak). The one
  exception is `PATCH /api/projects/{project}`: on an archived project it takes reactivation only
  (`reactivate`: product owner, admin; the body exactly `{status: active}`, else 403).
  `ArchivedProjectWritesTest` sweeps the live route table (both surfaces, admin and agent; every write
  works again after reactivation); `ArchivedProjectCanBlocksTest` reads every session GET route and
  asserts every `can` and `meta.can_*` flag is false but `reactivate` and the `view_*` ones.
- Membership + role resolve through **one lookup, `User::roleOn($project)`**. It reads the user's
  `projects` relation as a property, so Eloquent loads the memberships once and every later check in the
  request answers from memory (the CREW-CRAFT `$user->privileges` pattern). Every policy,
  `Project::roleFor()` and `ProjectRole::assignableBy()` use it.
  Do not query `project_user.role` for the caller anywhere else. The one deliberate exception is the
  last-owner guard in `ProjectMemberController`, a single fresh read of the *target* in a write path.
  Policies compare the result against role strings.
- The loaded memberships are not refreshed within a request after a membership write. That is accepted:
  no request re-checks a role in a way that could flip after its own write.
- **List endpoints are constant-query.** Rows get the already-bound project via
  `setRelation('project', $project)`, so `can` checks never lazy-load it. `manageMember` reads a roster
  row's `pivot.role` (guarded by `pivot.project_id`) instead of loading each member's memberships.
  `IndexQueryCountTest` pins every human list endpoint: its query count must be the same for 1 row as for
  4, and it must pass with lazy loading prevented.
- **Existence privacy:** a project the user may not `view` is a **404** on every route under
  `{project}`, reads and writes alike, on both surfaces: the `project.visible` middleware
  (`EnsureProjectVisible`), the one such check, ahead of validation, policies and `project.writable`.
  Controllers and form requests do not repeat it. A member refused a write gets **403**. Roadmaps add
  their own `viewRoadmaps` 404 (`PresentsRoadmaps::guardRoadmapsVisible`).
- Model↔Policy auto-discovery; no explicit registration.
- Testing `create` (which takes a `Project`, no instance yet) uses the array form:
  `can('create', [Sprint::class, $project])` — the argument's type picks the policy.

**Slugs.** Project, story and sprint slugs all follow one format, `App\Support\Slug::RULE`: lower-case
letters and digits in words joined by single hyphens (`^[a-z0-9]+(?:-[a-z0-9]+)*$`), enforced in every
request that sets one, on both surfaces. A slug ends up in URLs, so dots, slashes and percent signs can
never get in. And a crafted value in a URL segment never reaches another endpoint: the router decodes the
path before it matches, so an API path with an encoded slash or backslash (`%2F`, `%5C`) is a 404 before
routing (global middleware `RefuseEncodedSeparators`), or `/api/projects/alpha%2Fmembers%2F5` would land
on the members route. Gotcha: MariaDB compares slugs case-insensitively, so `ALPHA` finds `alpha`.

**Projects** — `projects(slug unique, name, description, status, goals?, priorities?,
definition_of_done json, module_tags json, config json, ...)`. `goals`/`priorities` are nullable prose framing. `config` is an inert legacy JSON
column: nothing reads it, the API neither takes nor returns it (sending one is a 422, `prohibited`), and the
model's `$attributes` gives a new project `{}` (the column is NOT NULL without a default). `definition_of_done` is the team's **Definition of Done**: an ordered
list of strings (`[]` by default; MariaDB gives a JSON column no default, so the model's `$attributes`
does). It replaced sprint-level criteria: stories carry their own acceptance criteria, and the
Definition of Done applies to every story the product owner accepts. **The whole Scrum Team owns it**:
product owners and developers edit it (`ProjectPolicy::editDefinitionOfDone`, both surfaces, and the
project row's `can.edit_definition_of_done`), stakeholders read it; every other setting stays the
project `update` policy (product owner, admin). `module_tags` is the same kind of
list (`[]` by default): the names a work package can carry (below). Archive (status → `archived`), never hard-delete. `project_user(project_id,
user_id, role)` unique on `(project_id, user_id)`.

**Repositories** — `repositories(project_id, name unique in the project, url)`: a project may
run several in one Scrum environment. No branch is kept: teams use git differently, and the hub implies no
branching model. The URL is any remote, so also `git@host:...`, and is not checked as a
URL. A work package names one (`work_packages.repository_id`, null while it has none); stories and sprints name
none, as they may span repositories. Any member reads them on the project row (`repositories`, one query for a
list) or through the agent API; a product owner writes them, in the dashboard only (project `update` policy). A
repository with work packages cannot be deleted (422 on `repository`), and renaming one tells its work packages,
which show the name. They were added by hand when `projects.repo_url` was dropped, so older work packages may
have none.

**Roles** (per-project pivot, agile vocabulary; the string values live in the `ProjectRole` const class):
- `product-owner` — owns the backlog: full story CRUD, full sprint CRUD + approve. Runs the team:
  adds/removes/re-roles `developer` and `stakeholder` members (never another owner).
- `developer` — executes: view stories/sprints, **update** a sprint and edit the Definition of Done; no create/delete/approve/cancel, no backlog authoring.
- `stakeholder` — their projects only; read stories, every request and the roadmaps, submits requests and
  comments; reads no sprint or work package (`SprintPolicy::viewSprints`): they follow progress through
  request and story status.
- `is_admin` (global) bypasses all per-project checks. What you *do* is the pivot role; *how you log in*
  is the auth mechanism.

**Membership management.** The `project_user` pivot is managed through the members API (below), gated by
membership methods on `ProjectPolicy`: `viewMembers` (any member, read-only), `manageMembers` (product-owner
adds members / the tab is editable), `manageMember` (act on a *specific* member — a PO may never touch another
product-owner), and `assignRole` (a PO may assign only `developer`/`stakeholder`, so granting `product-owner`
is 403). Admins bypass all four via `before()`. **Invariant:** a project must keep at least one product-owner —
removing or demoting the sole owner is a 422 (even for an admin; they promote another owner first).

**Agent-token management.** A token belongs to its owner, who creates, lists, renames, links and revokes it. On
`ProjectPolicy`: `viewTokens`/`createToken` (any member; a developer/stakeholder sees only their own tokens),
`linkToken` and `configureToken` (the token's owner alone: the abilities `before()` gives an admin no bypass
on), `removeToken` (the owner, or `manageProjectTokens`: product-owner, admins bypass), which takes the token
off that project only. On `AgentTokenPolicy` (registered in `AppServiceProvider`, as Sanctum's model is not
discovered): `rename` (the owner alone, no admin either) and `revoke`, the whole token (the owner or an
admin). A token off its last project stays with its owner. No custom Sanctum model: the `description` column
is written via `forceFill` on the new token.

**The installation** — `installations(palette json, logo_path?, logo_width?, logo_height?, installation_code?, license_code?, license_date?, license_accepted_at?, license_version?, license_accepted_by?)`, **one row**
for the whole installation (`Installation::current()`: the row, or an unsaved default; reading never
writes). It holds the **brand** an admin sets: `palette` is only the brand colours that differ from the
default, by token name (`Installation::PALETTE`: `pitch-black`, `pale-oak`, `rosy-copper`, `oak-brown`;
six-digit hex, stored lowercase; `{}` is the default look; a saved colour no longer in the palette is left out when read, `Installation::colours()`), and the logo is a WebP
(`WebpEncoder`) on the request images disk, raster only (an SVG can carry script and the logo is public).
`InstallationPolicy`: anyone signed in views, an admin (`before()`) updates. **The SPA shell carries the
brand** so it shows before anyone signs in and without a flash of the default look: `<style id="brand">`
sets the custom properties on `html:root` (outranks app.css's `:root` whatever loads last; Vite injects the
CSS late in development) and `<script type="application/json" id="installation">` holds
`{palette, logo:{url,width,height}|null, license:{active, expires_on}, uploads:{image_max_mb}}` for the SPA. The colours are validated hex, so they go into the
CSS as they are. The brand belongs to no project, so a change is **not pushed**: other tabs see it on their
next page load. A new logo replaces the old file (deleted by the controller after the save).

**The DBADB licence** — Memrego asks 10 euro a year per installation; one licence, no tiers. It is bought on
the Memrego website, which signs it; the app only checks it, so nothing in this repo can make one. Taking
the check out of the code stays possible: a breach of the licence, and an accepted risk. A licence is for one
installation: `installations.installation_code`, six random capital consonants (`BCDFGHJKLMNPQRSTVWXZ`, no Y),
made the first time someone asks for it (`Installation::withCode()`, row-locked so two people get the same
one) and never changed. The licence itself is `license_code` with `license_date`; the code is never sent to the
SPA. `Installation::licenseExpiresOn()` checks the code each time (one that no longer verifies counts as
none) and is a year after the licence date; `licensed()` is true through that day. **Anyone signed in licences the
installation** (`InstallationPolicy::license`); only an admin removes a licence. Like the brand, a licence
change is not pushed: other tabs see it on their next page load.

**Accepting the licence** — every installation needs `make:admin` for its first user, so that command shows the
licence's address and version (`config/licence.php`) and wants a typed yes, or `--accept-licence` for a
scripted install; a run that cannot ask fails and names the flag. The admin and the acceptance
(`license_accepted_at`, `license_version`, `license_accepted_by`: the admin's email, kept as text) are saved
together. A version accepted once is not asked again; raising `version` asks at the next `make:admin`.

**The licence code** (`App\Support\LicenseCode`) — made by the Memrego website and checked here, offline. The
website signs this exact text with its Ed25519 private key, the date as YYYY-MM-DD:
`memrego-license:v1:<installation code>:<licence date>`. The code is the 64-byte signature in base32
(RFC 4648 alphabet, upper case, no padding): 103 characters, checked in any case and with spaces or dashes
between groups. The app has only the public key (`config/licence.php`, base64; `LICENCE_PUBLIC_KEY` overrides
it for testing). **The default is empty until release: fill in the real key there**, as without one every code is
refused. Worked example, with a test key no real installation accepts (`Tests\SignsLicenses`):
  - Private key seed (32 bytes, base64): `QcmjJagpXAWrS2+Dt/qY1o7p9hmTZJh9EPNq7lXRGi0=`
  - Public key (base64): `Te00nq0bmWpTELLaXZ9XCtAOE+t9iYdnRJEseYTzpVg=`
  - Signed text: `memrego-license:v1:KRTBNW:2026-12-16`
  - Licence code: `BCCQUG7POFKPWLKTNP7P3B3PRLV57TN377C6LBPCKVEB4XT5CVNM3U6JPTXBQMXL55W64UNLDJSRY4GVPEBNGKPOYADFBSDFJDKUAAA`

**Deleting a user** (`UserController::destroy`, `UserPolicy`) — an admin deletes any account, a user their
own, nobody else; the last admin cannot be deleted (422 on `user`). **Your own account needs your current
password** (`DestroyUserRequest`: `password`, `current_password`; 422 on `password`), so a stolen session
cookie alone cannot delete it; an admin deleting someone else is not asked. The endpoint does the cleanup itself,
in one transaction, no model hook: every work package they hold is unassigned through the model (open and
in-progress ones go back to the pool as `open`; done ones stay done without an owner, and stay editable),
their tokens are revoked one by one, the account is deleted, and each of their projects is touched and
told with the work packages that changed. Deleting your own account signs you out. **What they wrote
stays, without an author**: the foreign keys null it (`submissions.user_id`, `user_stories.created_by`,
the sprint's `shaped_by`/`approved_by`/`closed_by`, comments' `user_id`), and the SPA names them
"Deleted user" (`DELETED_USER`, `shared/text.js`). Their **votes and memberships go** with the account
(cascade). A project may be left without a product owner: the "last product owner" rule guards only
removing or demoting a member, and an admin assigns a new one. Rows that only *name* the deleted user
(requests, stories, sprints, comments) are not told live; they read "Deleted user" on their next fetch.

**User stories** — `user_stories(project_id, slug, title, description md, acceptance_criteria json,
status, created_by?, ...)`, unique `(project_id, slug)`. `acceptance_criteria` is an **ordered list of
strings** like the Definition of Done (`[]` by default through the model's `$attributes`; at most 500
characters an item). Writes on both surfaces take the list; text is still taken for older clients and
split one line per item, list markers and checkboxes dropped, and `null` clears it
(`TakesAcceptanceCriteria`). The migration converted the old markdown the same way.
**Statuses are backed enums** (`SprintStatus`, `UserStoryStatus`, `WorkPackageStatus` in `app/Models`), cast on
their models, each with an explicit map (`transitionsTo()`, `canMoveTo()`); JSON carries the string value, and
request input is turned into the enum (`from`/`tryFrom`) before it is compared. `UserStoryStatus`:
`backlog|shaping|ready|in_sprint|done|archived`, `canMoveTo($to, $reopen)` — a `done` story can't silently regress;
`reopen: true` routes `done → backlog` (else 422). `destroy` archives.
**Every move is an action** in `app/Actions/Stories`, called by both surfaces: `AcceptStory`,
`ArchiveStory`, `ReopenStory`, and `MoveStory` for a plain write's `status` (the map; archive and reopen
handed to their actions; `refuseIllegal()` is the map check, which the agent surface runs before its own
`ready` rules so an illegal move reads the same on both). Each owns its guard (422 on `status`), its
requests following and its one `ProjectChanged`; the update writes the fields and moves in one
transaction, so a refused move writes nothing.
**`ready` is a product owner's word** that a story is ready for implementation: agents plan only from those. A
person gives it in the dashboard (Mark ready and Not ready on the story page, the status label "Ready for
implementation"; the sprint page's own "Ready" pill still means all of a story's work is done). On the agent
surface a story cannot be set to `ready`, created as `ready` or `in_sprint`, or moved to `in_sprint` except from
`ready` (422), and sprint create and update refuse a newly attached story that is not ready, naming it, before
writing anything; stories already in the sprint are left alone. The dashboard is not held to this, on purpose: a product owner may
put a story in a sprint while still finishing it, so attaching does not mark it ready. Editing a ready
story leaves it ready; one that leaves a sprint goes to `backlog` and is marked again.
**`done` is the product owner's acceptance**, not a plain status: `UserStoryStatus::assignable()` (all
but `done`) is what store/update accept on both surfaces, so no plain write, human or agent, sets it.
Only the session-only `accept` action does, and only from `in_sprint` (422 otherwise);
`UserStoryPolicy::accept` is product owner and refuses a token, like sprint approve. Accept takes
`criteria` and `definition_of_done`, each a list of true/false by item position (optional), and records
them as a `story_acceptances` row (`user_story_id`, `accepted_by`, and both lists as `{item, met}` with
the item texts copied, so the record survives later edits; one row per accept). The ticks are a record,
never a gate: a missing or false tick does not refuse the accept. Nothing reads the record yet.

**Sprints** — `sprints(project_id, slug, name, goal, start_date?, end_date?,
risks?, status, shaped_by?, approved_by?, approved_at?, closed_by?, closed_at?, ...)`. **A story is in
one sprint at most**: `user_stories.sprint_id` (nullable, `nullOnDelete`; `Sprint::stories()` hasMany,
`UserStory::sprint()` belongsTo), null in the backlog. A closed sprint keeps only the stories accepted in
it. The migration that replaced the old many-to-many pivot kept one sprint per story (`keep()`: the
running one, else the newest proposed, else the newest; links the story had left, returned at close or in
a cancelled sprint, were dropped) and dropped the pivot and its close `outcome`.
A sprint is a timebox: `start_date`/`end_date` (`Y-m-d`, cast `date:Y-m-d`) are **required on create**
(end on or after start; a one-day sprint is fine) but nullable in the table, so sprints from before dates
existed stay valid. An update may send one date; `UpdateSprintRequest::after()` checks it against the
stored other. A sent date can change but never be cleared (422 on null).
**A started sprint is locked**: on an `in_progress` or `review` sprint
(`SprintStatus::started()`), a write that *changes* `goal`, `start_date` or `end_date` is a 422 on that
field, on both surfaces (`UpdateSprintRequest::after()`); sending the stored value is fine, since the
Edit form sends every field. To change them, cancel the sprint. Proposed, done and cancelled sprints stay
editable. A sprint has **no criteria** (the project's Definition of Done replaced them; the column and
its data were dropped) and no tasks (see Work packages); legacy `acceptance_criteria` and `tasks` on
sprint writes are ignored.
`SprintStatus` (`proposed|in_progress|review|done|cancelled`) maps `proposed → in_progress|cancelled`,
`in_progress → proposed|review|done|cancelled`, `review → in_progress|done|cancelled`, and nothing out of `done` or
`cancelled`, and `cancelled → proposed` (uncancelling: approve it again to start it).
**Every move is an action** in `app/Actions/Sprints`, called by both surfaces: `ApproveSprint`,
`CloseSprint`, `CancelSprint`, `UncancelSprint` (a write to `proposed`), `UnapproveSprint`, `SendSprintToReview`,
`SendSprintBack` (review → running). Each owns its
guard (a 422 on `status`), its transaction, its cascade and its one `ProjectChanged`; controllers keep
authorisation and input. A plain write's `status` goes through `MoveSprint`, which hands it to the move's
action or refuses it; the update writes the fields, syncs the stories and moves in one transaction, so a
refused move writes nothing, and passes the stories it changed for the one notification.
**Approving starts the sprint**: there is no `approved` status (Scrum has no gap between planning and the
sprint). `approve` takes only a `proposed` sprint (approving again would reset accepted stories), moves it
to `in_progress`, records `approved_by/at` and moves its stories to `in_sprint` (`Sprint::moveStoriesTo`).
**Taking back an approval** (`unapprove`, for a misclick; the `approve` ability, so product owner and never a
token) takes only a running sprint with no accepted story (422 on `status`): it goes back to `proposed`,
`approved_by/at` are cleared and its stories go to `shaping`. Work packages keep their status, so one may
stay `in_progress` in a proposed sprint. A plain write to `proposed` stays uncancelling only.
No plain create/update may start a sprint: a create can't set a started status (`StoreSprintRequest`), and
an update reaches `in_progress` only from review. `close` (Sign off, from running or review) is the only
way to `done` (`assignable()` excludes it) and records `closed_by/at`. `review` is how an agent (or a
human) says the work is finished; it emails the product owners who are not in the app.
**Cancelling** (`SprintPolicy::cancel`, product owner only) **empties the sprint**: each story is archived
or goes back to the backlog, out of the sprint, as a direct system action (`CancelSprint`). The cancel
endpoint takes the choice per story (`stories: {slug: archive|backlog}`, `CancelSprintRequest`); a story
without a choice is a 422 on `stories`. A write to `cancelled` (`MoveSprint`, both surfaces; the agent's
only way) sends no choices, so it is refused (422 on `status`) while the sprint still has stories: the
agent sends each back to the backlog or archives it first. Uncancelling proposes an empty sprint. Other
moves leave stories alone.
**Moving a story between sprints** (`GuardSprintMove`, before anything is written): adding a story that is
in a running sprint (`in_progress`/`review`) to another is refused, naming that sprint (422 on `stories`, or
`sprint` on the plan endpoint); out of a proposed sprint it moves only when the request confirms it
(`move: true`; a 422 on `move` naming the sprint otherwise); from no sprint or a closed one it moves freely.
This holds on sprint create and update (both surfaces, `refuseMoves()`) and the story's plan endpoint. A
moved story's work packages stay where they are. The agent's not-ready check skips stories in a proposed
sprint (their readiness was checked when they were planned). **Back to the backlog always leaves the
sprint**: the plan endpoint with `sprint: null`, a status write to `backlog` (`MoveStory`), reopening a
done story (`ReopenStory`) and closing; archiving (`ArchiveStory`) leaves an open sprint, while an accepted
story archived later stays in its closed sprint. Each tells the sprint it left.
Changing a sprint's `stories` list moves the stories as the plan endpoint moves one: one added to a
proposed sprint goes to `shaping`, to a started one `in_sprint`, one removed to `backlog` (done and archived
ones keep their status; a done or cancelled sprint's list moves none). The sync lives in the
`SyncsSprintStories` trait, shared by human and agent controllers. A move that moves stories lets their
requests follow (`followStories`) and tells them after the sprint.
A change of the stories list changes the sprint and every story it added or removed (a story's sprint is
part of the story): `syncStories` touches the sprint, moves the stories of a started sprint through the
model, touches each story it added or removed and each sprint a moved story left, and returns them; the
endpoint lists them after the sprint and answers the stories (the removed ones included). Close, cancel and
update also answer the stories that left. Every write goes through the model:
`NoMassWritesTest` fails on an update or delete called on a query. A data migration moved sprints that were `approved` to `in_progress`.
**Deleting** a sprint (agent surface only) sends its open stories back to the backlog and deletes its work
packages through the model first, and tells all of them. **Closing** takes **no decisions**. Stories are accepted beforehand, one by one, on the sprint page
(against the Definition of Done). Only a started sprint closes (422 otherwise). In one transaction,
each story already `done` stays in it; every other story goes to `backlog`, out of the sprint (per-story
updates, so requests follow); work packages stay on the closed sprint exactly as they are (they only mean
something within their sprint). Nothing moves into another sprint: unfinished work goes back to the
product backlog to be re-prioritised. The request body is ignored. The gates (404 for a non-visible project, then the `close` policy) sit in
`CloseSprintRequest::authorize()`.

**Work packages** — the unit of **parallel work** within a sprint, created by the developers (humans or
agents) at planning and during the sprint; no product-owner gate. `work_packages(sprint_id,
user_story_id?, position, title, description?, checklist json, module?, status, assignee_id?, ...)`. Work packages are deleted with their
sprint. **A work package belongs to a sprint and, optionally, to one of that sprint's stories**: it is
added on the sprint page (linked or loose) or on the story page (linked to that story).
- **Details**: `title` (required; the old `text` column, renamed: existing work packages kept their text as
  the title), a markdown `description`, a `checklist` of `{text, done}` items in order (`[]` by default,
  replaced whole on write) and a `module`: one of the project's `module_tags`, by name (a 422 otherwise), and a `repository`, by name, one of
  the project's: on create the only one by default, required among several, refused while there are none; on update
  it may move, never to none. Reads carry the name; agents are not filtered by it, as they see everything.
  **Gotcha:** removing a tag from the project leaves it on the work packages that carry it; the dialog still
  shows it. Writes still accept `text` as the title, for hub CLIs older than 0.3.0.
- **Story link**: optional, and only to a story of the **same sprint**. Writes send `story` (a slug, or
  null to clear); anything else is a 422 on `story`. Setting it needs the `update` (text) right. The FK
  nulls on story delete, but removing a story from the sprint does **not** clear links to it (gotcha).
  Human payloads carry `story:{slug,title}|null`, agent payloads the slug.
- `WorkPackageStatus` is `open|in_progress|done` and free to move, with these rules. Only an **assigned**
  work package can be `in_progress` (422). **Any change of assignee resets it to `open`**, and re-assigning
  the same person is a no-op. Finishing work packages never finishes the story: the product owner accepts it.
- **A done work package names who did it** (request #80: done work packages without an owner skewed who
  did what). Setting `done` on an unassigned one needs `assignee_id` in the same PATCH (422 otherwise),
  authorised like an assignment, so a developer names only themselves; `assignee_id` is refused on any
  other PATCH. A done work package cannot be claimed, handed over or released (422 on `user_id`); a
  product-owner (`WorkPackagePolicy::reassign`) corrects its assignee and it stays `done`, the one
  assignee change that does not reopen.
- **Work is taken only from a running sprint** (request #82): claiming, assigning someone and starting
  (`in_progress`) are refused while the sprint is proposed, in review, done or cancelled (422 on `user_id`
  or `status`), for everyone, admins and product owners included (`refuseUnlessRunning`, an action rule
  because admins bypass the policy). Shaping (creating and editing
  work packages), releasing and marking done stay open. Gotcha: a product owner cannot pre-assign while
  shaping, nor correct a done work package's assignee once the sprint has ended.
- `WorkPackagePolicy`:
  - any member reads;
  - product-owner and developer create and edit;
  - product-owner deletes;
  - status changes by the assignee or a product-owner;
  - `reassign` (correct who did a done one): product-owner;
  - `comment`: product-owner and developer;
  - assignment: a product-owner assigns anyone; a developer **claims** an unassigned work package for
    themselves only, and **hands over or releases** their own;
  - admins bypass via `before()`.
  The assignee must be a developer or product-owner of the project; that is an action 422, not a
  policy rule, and it holds for an **admin too** (the message says so). What an admin is gets revisited
  with multi-tenancy.
- **Assignment has one winner.** In a transaction the row is read again under `lockForUpdate`; the write
  only lands (saved through the model) if the assignee is still the one the request authorised against,
  and otherwise it is a 409. This stops two parallel claims from silently overwriting each other. Two
  agents of the *same* human are not a conflict, because a repeat claim is a no-op.
- Work packages are released (unassigned and reopened; done ones keep their assignee) when the member is
  **removed** from the project or **demoted to stakeholder**, and the notification lists each one. A
  deleted user's are unassigned by the FK (no endpoint deletes users).
- A work package change does not change its sprint: the notification lists the work package only, and
  the SPA marks its sprint itself (the event log's changed marks).
- **Every move is an action** in `app/Actions/WorkPackages`: `ClaimWorkPackage` (claim, hand over, or a
  product owner's correction of a done one), `ReleaseWorkPackage`, `StartWorkPackage`, `FinishWorkPackage`,
  `ReopenWorkPackage`, and `MoveWorkPackage` for an update's `status` (`refuseIllegal()` runs the move's
  guard before the `changeStatus` check, so a 422 comes before a 403 as it always has). Each owns its
  guard, its write and its one notification; the claim and release share the locked write
  (`Concerns\TakesWork`). Reads, validation and who may (the policies) stay in the
  `Concerns\ManagesWorkPackages` trait, shared by the human and agent controllers; an update's edits are
  filled on the model and saved by the move's action, in its one notification. Positions are `max + 1`, so two created at the same
  instant can tie. That is accepted as cosmetic.
- **Comments** — `work_package_comments(work_package_id, user_id?, body)`, plain text up to 2000
  characters, cascading with the work package; a deleted author nulls `user_id`. On **both surfaces**
  (agents coordinate through them). Read by whoever sees sprints, added under
  `WorkPackagePolicy::comment`, deleted by the author, a product-owner or an admin
  (`WorkPackageCommentPolicy`); never edited. Adding or deleting one `touch()`es the work package and
  notifies it, so its `comment_count` moves. Both controllers share `ManagesWorkPackageComments`.
- The data migration `move_sprint_tasks_json_to_table` converted the old JSON checklists into
  `sprint_tasks` rows. It is history now: it can't run against the renamed table, and its test was removed.

**Submissions** — `submissions(project_id, user_id?, user_story_id?, type[feature|bug], title, body md,
status, decline_reason?, ...)`. `user_id` is the submitter; deleting the account nulls it and the request,
its images and its story link stay (`filed_by: null`; only the product owner may then edit it). The hub's front door: **anyone in the project may submit and reads every
request; only the product owner triages.** `SubmissionStatus` = `new|promoted|done|declined` answers "does this need attention?":
`new` needs a decision, `promoted` means a story is attached (we are doing it), `done` means that
story is done (it shipped), `declined` means we are not doing it. Hard delete exists only on the agent surface.
- **Moving a request to another project** (`PUT …/submissions/{submission}/project`, body `{project: slug}`,
  human surface only: no agent route, the hub CLI cannot move one): a request filed in the wrong project
  goes to the right one, keeping its type, title, body, status, submitter and images. `SubmissionPolicy::move`
  allows its submitter or the product owner (an admin counts as one), and only to a project the mover is a
  member of (403 otherwise); a request with a story attached belongs to that story's project and stays
  (422: detach first). The request's `can.move` tells the detail page whether to offer it; the target is
  picked from the viewer's other active projects (`MoveDialog`). The image files stay where they are
  (`request-images/{old project}/{request}/…`: the path is a storage key, not an address) and the image
  endpoint serves them under the new project. Both projects are told, see "Live updates".

**Request images** — `submission_images(submission_id, path, width, height, size)`, oldest first, kept apart
from the body. Whoever may `update` the request adds and removes them; whoever may `view` it sees them. An
upload (`StoreSubmissionImageRequest`: JPEG, PNG, GIF or WebP, at most `limits.image_max_mb`) goes through `WebpEncoder`
(GD): WebP, at most 1920px on the longest side, quality 80 stepping down to 35 and then the size by a quarter
until it is at most 1 MB; a file GD cannot read is a 422. Both surfaces share `ManagesSubmissionImages`.
- **Private files, an authorised endpoint.** The files live on the disk `filesystems.request_images.disk`
  (`REQUEST_IMAGES_DISK`, default `local`, i.e. `storage/app/private`) under
  `request-images/{project}/{request}/{uuid}.webp`; the disk does not serve them (no `serve` on `local`).
  Payloads carry `images:[{id,url,width,height,size}]`, where `url` is the image's endpoint on the caller's
  surface: `GET …/submissions/{submission}/images/{image}` (human, session) or its agent twin (token), gated
  by the request's `view`. The URL is stable and the endpoint answers `Cache-Control: private,
  max-age=31536000, immutable` (an image never changes; a new one gets a new id), so applying a fresh
  payload never downloads an image again. A row whose file is gone from the disk answers 404, not 500. Signed, expiring URLs were dropped: they changed on every payload
  (the browser re-downloaded each image) and let anyone with a leaked link in. The endpoint streams from the
  disk, so S3 is configuration (`REQUEST_IMAGES_DISK=s3`, the AWS values, `league/flysystem-aws-s3-v3`), at
  the cost of the traffic going through the app.
- **Deleting removes the files.** `SubmissionImage` deletes its file when the row goes; `Submission`'s
  `deleting` hook deletes its images one by one first (the FK cascade alone would leave files behind). Bulk
  delete and the agent hard delete both go through the model, so both clean up.
- **An image change is a change to its request.** `ManagesSubmissionImages` (`addImage`, `removeImage`,
  both surfaces) `touch()`es the request explicitly after the image is stored or deleted, so its
  `updated_at` moves and it is notified. No hook or `$touches` (a raw update past the model). Gotcha:
  `updated_at` has second precision, and a touch in the same second as the last save changes nothing, so
  it saves and notifies nothing (accepted).

`user_story_id` is the **covering story** — what answers the request, recorded at triage. It is a
single nullable FK, not a pivot: one request, one story that answers it (several submissions may
point at the same story). Declared `nullOnDelete`, because the record of what someone asked for must
outlive the story that answered it — a hard story delete clears the link and keeps the submission,
and archiving (what `destroy` actually does) leaves the link intact. A hard story delete therefore
leaves a `promoted` request without a story; nothing corrects that automatically.

**The status follows the story.** Attaching a story promotes the request (from `new` or `declined`),
or makes it `done` if the story already is; detaching returns it to `new`. `promoted` is never set by
hand. `Submission::followStories($ids)` is the one sync (`done` while the story is done,
else `promoted`). It returns the requests that changed (one already in line is not saved), for the
notification. Every endpoint that changes a story's status calls it: story update, accept, plan and
archive (both surfaces), and the sprint approve, cancel and close. Archiving a done story therefore sends its requests
back to `promoted` (archiving semantics are still to be decided). **The product owner may also set the
status by hand**: decline, reopen (to `new`) and done (`TriagesSubmissions::setStatusByHand`), with or
without a story. An attached story stays attached, and the story's next status change sets the
request's status again (`followStories`): a hand status lasts until the story moves.
A decline may carry an optional `reason` (`DeclineSubmissionRequest`, at most 1000 characters), stored as
`decline_reason` and shown to the requester; reopen, done or attaching a story clears it.
Rows from before this rule were not migrated and may still be inconsistent.

**Two abilities, neither frozen by triage.** `update` (content: `type`, `title`, `body`, via `PATCH`)
belongs to the submitter or the product owner at any status; `PATCH` refuses `status` and
`user_story_id` (422, `prohibited`) rather than dropping them. `triage` (the four triage endpoints)
belongs to the product owner alone (admins bypass), so a submitter can never promote or decline their
own request. Both controllers share `UpdateSubmissionRequest`, `AttachSubmissionStoryRequest` and the
`TriagesSubmissions` trait (the state changes). Edits after triage are not recorded anywhere yet
(story `45-request-change-log`).

**Votes and comments** — each level has its own audience. **Requests** are the stakeholders' voice:
they vote and comment there. **Story comments** are the thread between the product owner, the
developers and their agents. **Work package comments** (above) are the developers'. Votes are on
requests only. **Sprint comments** are the same thread about the sprint as a whole, for whoever sees
sprints (no stakeholder). Agents read and add story and sprint comments and read request comments (Agent API below); every
other write is on the session surface. Both story comment controllers share `ManagesStoryComments`, both sprint ones `ManagesSprintComments`
(read, add); edit and delete are human-only.
- `submission_votes(submission_id, user_id, value)`. `value` is a signed `±1` (`SubmissionVote::UP/DOWN`), and
  a unique `(request, user)` index makes a re-vote replace rather than duplicate. Votes cascade on request and
  user delete. Any member votes on an **open** request (`new` or `promoted`); a done or declined one keeps
  its tally and takes no vote or withdrawal (422 on `status`). Votes are **advisory**: nothing sorts or filters
  on them. Stories take no votes.
- `story_comments(user_story_id, user_id?, body, edited_at?)` and `submission_comments(submission_id, user_id?,
  body, edited_at?)`, the same rules: body plain text, max 2000 characters; comments cascade with their owner; a
  deleted author nulls `user_id` and the comment stays ("Deleted user"). "Edited" means `edited_at` is set, which
  the update stamps; it is deliberately not inferred from `updated_at`, which has only second precision.
- **Every comment names its agent, as chat does.** All six comment tables (story, request, sprint, work package,
  roadmap, milestone) carry `token_id?` and `agent_name?`: `Controller::authorship()` fills them from the
  writing token (null from a session), and every comment resource returns `agent` next to `author`. Revoking
  the token nulls `token_id` and keeps `agent_name`.
- `sprint_comments(sprint_id, ...)` has the same shape and rules; a sprint row carries `comment_count`, and the
  thread stays open once the sprint is closed.
- `StoryCommentPolicy`, `SubmissionCommentPolicy` and `SprintCommentPolicy`: **update is author-only, with no admin bypass**
  (moderators remove comments, they never rewrite them). **Delete** is allowed for the author, the project's
  product-owner, or an admin. Reading and adding follow the owner's visibility (any member).
- **A vote or a comment is a change to its owner.** Casting or withdrawing a vote and adding, editing or
  deleting a comment `touch()` the request or story (as an image change touches its request), so its
  `updated_at` moves and every other tab is notified of the new tally, count or text.
- A story row carries `comment_count` (`UserStory::scopeWithRowFor($withSprints)` / `loadRowFor()`). A request
  row carries `up_votes`, `down_votes`, `my_vote` (the viewer's `up|down|null`) and `comment_count`
  (`Submission::scopeWithRowFor($userId)` / `loadRowFor()`: count sub-queries plus the viewer's own vote under a
  user-constrained `votes` relation, so there is no N+1). `presentRequest` hydrates a row that was not, so every
  request response carries the tally and a store never takes a row with zeros.

**Project chat** — `chat_messages(project_id, user_id?, token_id?, agent_name?, sender[agent|human], body)` and
`chat_reads(project_id, user_id? | token_id?, last_read_id)`: **one chat per project** for every member and
every agent on it (story 116). Agents report progress there each turn; questions about the work go to story
and work package comments, never the chat. A message names its person (`user_id`: who wrote it, or the
agent's owner) and, from an agent, the agent by its token's name (`agent_name`); `token_id` nulls when the
token is revoked, so **revoking a token keeps its messages**. Read state is a mark per reader per project (a
person or an agent token): everything up to `last_read_id` is read, and a mark moves only to the last
message fetched, so one posted meanwhile stays unread. A person's own messages are never new to them; their
agents' are. A new agent token without a mark starts at its creation, not the whole history. The migration
carried the old per-token chats over, read by every member and every token. **Clearing**
(`ProjectPolicy::clearChat`: product owner or admin, no agent route) removes every message up to and including one,
for everyone; the page picks the last message of a day by the viewer's calendar, so exactly the number it showed
goes. Read marks stay, so unread counts hold. Both controllers share
`ManagesChat`.

**Roadmaps** — a project's scenarios for its future. `roadmaps(project_id, name, description?, chosen,
created_by?, ...)` and `milestones(roadmap_id, position, title, description?, target_date?, reached_at?, ...)`, both
cascading (project → roadmaps → milestones); a deleted author nulls `created_by`. `RoadmapPolicy`: **every
member reads** (`viewRoadmaps`, stakeholders too) and comments; product owners and developers create,
edit and delete a roadmap and write its milestones, marking one reached too (`update` covers them, there is no
milestone policy);
only a product owner `choose`s; admins bypass. **At most one roadmap per project is chosen**: the choose
endpoint unmarks the one chosen before in the same transaction (no database constraint); `chosen` is never
written by create or update. Milestones are ordered by `position` (`max + 1` on create; the order endpoint
rewrites them). **Comments** — `roadmap_comments` and `milestone_comments`, the story comments' shape and
rules (`RoadmapCommentPolicy`, `MilestoneCommentPolicy`; both controllers share `ManagesRoadmapComments`).
A comment touches and tells its owner (the roadmap, or the milestone: not its roadmap). **No agent
surface**.

Status vocabularies are `final` const classes (not PHP enums); status columns store plain strings.

## REST API

Two surfaces, strictly separated by auth mechanism.

**Input is bounded.** Every rule that takes a string has a `max` (or an `in`, `exists`, `regex`, email or
password rule); every list has a `max` count. Markdown fields (descriptions, bodies, goals, priorities,
risks) take 20000 characters, a sprint goal 2000, comments 2000, a chat message 4000, names and slugs
255; lists of criteria, checklist and Definition of Done items 100. Past it is a 422 on the field.
`tests/Unit/TextFieldsAreBoundedTest` scans `app/Http` and fails on a single-line rule without a bound.
**Story references are checked with the request.** A sprint's `stories.*` must each be a story of the
project (`Rule::exists` scoped to the project; an unknown slug or one from another project is a 422 on
`stories.N`, never skipped). A work package's `story` must be one of its sprint's stories (`Rule::in` the
sprint's slugs; 422 "<slug> is not a story of this sprint.").
**Every response is built by a Resource** (`app/Http/Resources`, the agent's in `Resources/Agent`), its
fields listed one by one; never a model's `toArray()`, a model `present()` method or a hand-built map. A
Resource that needs context takes it in its constructor (the viewer for `can` blocks:
`DashboardSubmissionResource`, `UserResource`, `InstallationResource`; a count: `ChatUnreadResource`; a
name: `AuditEventResource`). `NewTokenResource` adds the one-time `plain_text_token`. `WhoamiResource`
answers unwrapped (`$wrap = null`), as the hub CLI reads it. The SPA shell's `#installation` JSON is
`InstallationResource` without a viewer (no `can`). `tests/Unit/ResponsesThroughResourcesTest` scans
`app/Http/Controllers` and fails on `toArray()`, `attributesToArray()`, a model `present()`, `map(fn … => [`
or a literal `'data' => [`.

**Every endpoint's rules live in its FormRequest** (`app/Http/Requests`), never inline: no controller or
trait calls `->validate(` (`tests/Unit/NoInlineValidationTest` scans for it). Shared rules are shared
requests: `CommentRequest` for every comment thread on both surfaces, `Save{Roadmap,Milestone}Request` for
create (POST) and edit, the work-package requests with `Concerns\WorkPackageRules` (project and sprint from
the route; it also takes an old CLI's `text` as `title`), `PageRequest` for the paged lists. Requests
authorise `true`; the policy runs in the controller after validation, so a malformed write by someone not
allowed gets 422 before 403.

**Human API** (`auth:sanctum` + `authvia:session`, session-only):
- `/api/projects` — index (admin all, else attached), show (404 if not attached), store (admin only;
  attaches creator as `product-owner` in a transaction), `PATCH` (product-owner writes, others read),
  destroy (admin, archives). All responses serialise through `ProjectResource` with a `can` block
  (`update`, `edit_definition_of_done`, `reactivate` (archived only), `comment` (any member: the comment
  boxes), `view_sprints`, `view_roadmaps`)
  and the overview card's numbers: `counts:{requests,stories,sprints}` (active ones: requests new or
  promoted, stories not done or archived, sprints in progress or in review) and `work:{total,done,
  in_progress}` (the work packages of the sprints in progress or in review). They are `withCount`
  subselects (`Project::withCounts()` on the index, `loadCounts()` on a single read), so the index costs
  the same queries for one project as for fifty; a test holds that. Every project read carries them,
  because the SPA keeps one row per project and would otherwise lose them on a show or an update.
- **The story row** (`UserStoryResource`) is one shape on every human endpoint that returns a story
  (index, show, every write, votes, comments), so the SPA's store replaces a row with any response. It
  is built from the attributes only (no loaded relation leaks in) plus the engagement,
  `created_by_name`, `sprint:{slug,name,status}|null` (an open sprint over the closed history; null for a
  stakeholder, whose rows load no sprints) and `can:{update,delete,accept}`. Hydrate with
  `UserStory::scopeWithRowFor($userId, $seesSprints)` for lists, or `PresentsStories::storyRow()` (which
  uses `loadRowFor`) for one story; the index stays constant in queries.
- `/api/projects/{project:slug}/stories` — `apiResource` scoped by slug within the project; index adds
  `meta.can_create`. The index takes `?status=` (a status, or `active` = backlog, shaping, ready, in sprint,
  `UserStoryStatus::active()`) and `?q=` (title, slug or description; `%`/`_` literal) from the shared
  `UserStory::filtered` scope, which the agent index uses too, and pages on request (`PagesOnRequest`,
  as submissions). Show and every write on this controller answer `{data: row, requests: [...]}`:
  `requests` is every linked request **complete, in the requests endpoint's shape**
  (`PresentsRequests::presentRequest`; every member sees them), because a status move makes them follow
  (`followStories`) and the writer's tab takes them from the response. `store` stamps `created_by`;
  destroy archives. The agent story endpoints keep their own lean shape.
  `PATCH …/stories/{story:slug}/accept` (product owner; no agent route) sets `done`.
  `PUT …/stories/{story:slug}/sprint {sprint: slug|null}` (product owner, `update` policy; no agent
  route) plans a story in one transaction: it leaves any other open sprint (closed sprints keep it as
  history), joins the target, and its status follows: `shaping` in a proposed sprint, `in_sprint` in a
  started one, `backlog` with null. Only an open sprint of the project is valid (`SprintStatus::open()`,
  422 otherwise); a done or archived story is a 422. Every sprint it left or joined is touched, told and
  answered as `sprints` (sprint rows), since a sprint's stories are part of it.
  A **rename** (story update, both surfaces) touches and tells the story's work packages, whose rows
  carry its title; the human update answers them as `work_packages`.
- `…/submissions/{submission}/vote`: `PUT {direction: up|down}` casts or switches a vote, `DELETE` withdraws
  it; open requests only (422 on `status`). Session-only (an agent token is rejected by `authvia:session`).
  Both return the request row (`{data: row}`) with fresh counts. Voting is idempotent; withdrawing when you
  have not voted is a no-op.
- `…/submissions/{submission}/comments`: as the story comments below, answering `request: row` where those
  answer `story: row`; `{comment}` is scoped to the request.
- `…/sprints/{sprint:slug}/comments`: as the story comments below, answering `sprint: row`; 403 for a stakeholder.
- `…/stories/{story:slug}/comments`: index (newest first), `POST`, and `PATCH`/`DELETE` on
  `/comments/{comment}`. `{comment}` is scoped to the story, so a comment from another story is a 404.
  `POST` and `PATCH` return `{data: CommentResource, story: row}` (`author{id,name}|null`,
  `edited`, `can:{update,delete}`); `DELETE` returns `{story: row}` (200). The story row carries the new
  `comment_count`, so the SPA applies it instead of counting by hand.
- There is no summary endpoint: the project dashboard's numbers are getters over the lists the SPA holds
  (see "Dashboard"). There is no done-at stamp on a request: "done this week" reads a done request's
  `updated_at`.
- `/api/projects/{project:slug}/sprints` — explicit routes (no destroy) under `scopeBindings()`, plus
  dedicated `approve`, `unapprove` (the approve ability) and `close` (product owner; `SprintPolicy` refuses
  tokens on them) and `cancel` (product owner). `store` stamps `shaped_by`, accepts a `stories` slug array.
  **The sprint row** (`SprintResource`) is one shape on index, show and every write: the attributes
  (`closed_by` is the id), `shaped_by_name`, `closed_by_name`, `stories_count`, `work_packages_count`,
  `work_packages_done_count`, `stories:[{id}]` (by slug; the stories themselves are not copied)
  and `can:{update,approve,close,cancel}`. Hydrate with `Sprint::scopeWithRow()` / `loadRow()`; the
  index stays constant in queries and adds `meta.can_create` (product owner). Show and every write answer
  `{data: row, stories: [...], requests: [...]}`: the sprint's stories (and any a stories change took
  out) as complete story rows, and their requests in the requests endpoint's shape
  (`PresentsStories::storiesWithRequests`), so the SPA applies each to its own store. The Definition of
  Done is the project's row, not the sprint's. The agent sprint endpoints keep their own shape.
- `PUT /api/projects/{project:slug}/definition-of-done {items: string[]}` — replaces the project's
  Definition of Done (`present` list, so `[]` clears it); product owner, developer or admin
  (`editDefinitionOfDone`), 404 for a non-member. Returns the project and notifies it.
- `POST /api/projects/{project:slug}/repositories`, `PATCH` and `DELETE …/repositories/{repository}` — write the
  repositories (project `update` policy); each answers with the project row.
- `PUT /api/projects/{project:slug}/module-tags {items: string[]}` — replaces the module tags the same way
  (distinct, at most 100 characters each; `UpdateModuleTagsRequest`), but product owner or admin only
  (project `update`).
- `…/sprints/{sprint:slug}/work-packages`: index (position order, constant-query), `GET
  …/work-packages/{workPackage}` (one, gated like the index: a stakeholder 403, a non-member 404), `POST`
  (appended, open, unassigned; `title`, optional details and `story`), `PATCH …/work-packages/{workPackage}`
  (the details, `story` and/or `status`, each authorised on its own), `PUT …/work-packages/{workPackage}/assignee
  {user_id|null}` (409 on a lost race), and `DELETE`. `{workPackage}` is scoped to the sprint's
  `workPackages()`. Rows are `WorkPackageResource` (the details and `comment_count`) with
  `can:{update,delete,change_status,start,claim,release,reassign,comment}` (start: an assigned, open one in
  a running sprint; claim: take it yourself while unassigned and not done, in a running sprint; release:
  unassign, not when done; reassign: pick anyone, a done one included;
  other hand-overs depend on the target and are not flagged); the index adds `meta.can_create` (product owner or developer). Show and every write
  answer `{data: row, sprint: sprint row}` (its counts moved); `DELETE` answers `{sprint: row}` (200).
  Comments: `GET …/work-packages/{workPackage}/comments` (oldest first, `can:{delete}` each), `POST`
  (`{data: comment, work_package: row}`, 201) and `DELETE …/comments/{comment}` (`{work_package: row}`);
  `{comment}` is scoped to the work package.
- `/api/projects/{project:slug}/submissions` — explicit routes (no destroy). Every member sees the
  whole queue (`SubmissionPolicy::view`: any member; a non-member gets 404). `?status=` (a status, or `active` = `new` + `promoted`,
  `SubmissionStatus::active()`), `?type=` and `?q=` (case-insensitive match on title or
  body; `%`/`_` literal; empty or non-string values ignored) come from the shared `Submission::filtered`
  scope, which the agent index uses too.
  **Paging is opt-in** (`PagesOnRequest` trait, both index actions): only a request with `page` gets one
  page (`per_page` 1–100, default 20) and `meta.{current_page,last_page,per_page,total}`; without it the
  full list comes back as before, so agents and the hub CLI are unaffected.
  **A request row is a Resource**, its fields listed one by one, the same in a list and on its own:
  `SubmissionResource` (agent: `id, project_id, user_id, user_story_id, type, title, body, status,
  decline_reason, created_at, updated_at, comment_count, user_story:{slug,title,status}|null, images`) and
  `DashboardSubmissionResource` (human: that plus `filed_by:{id,name}`, never the email, `up_votes`,
  `down_votes`, `my_vote`, `can:{update,triage,vote,move}`). No loaded relation leaks into it (the full
  `project` once did). `tests/Feature/Api/RequestShapeTest` pins both sets.
  `PATCH` edits content only. `POST …/submissions/delete` `{ids}` deletes several at once (product owner or
  admin, `deleteMany`; every id on the project, or 422 for the whole batch; 204); the index meta says
  `can_delete`.
  Images: `GET …/{submission}/images/{image}` (the file, `view`), `POST …/{submission}/images` (multipart
  `image`; 201 with the fresh submission) and `DELETE …/{submission}/images/{image}` (200 with the fresh
  submission, 204 on the agent surface), the writes `update`, on both surfaces; `{image}` is scoped to the
  submission.
  Triage: `PUT …/{submission}/story` `{user_story_id}` attaches, `DELETE …/story` detaches,
  `POST …/decline`, `POST …/reopen` and `POST …/done`; each returns the fresh submission. Payloads carry `can:{update,triage,vote,move}` and the covering story as a lean
  `user_story:{slug,title,status}` block (null when unlinked, eager-loaded so a queue costs one extra
  query). A `user_story_id` on another project is a 422 whose message does not reveal whether that
  story exists (the `exists` rule is constrained by `project_id` rather than checked afterwards).
- `/api/projects/{project:slug}/members` — the pivot management API (under `scopeBindings()`, so `{user}`
  resolves within the project's members → 404 for a non-member). `index` returns the roster as
  `MemberResource` (per-member `can:{update,remove}`) plus `meta:{can_manage, assignable_roles}`; `store`
  attaches a user, `PATCH` changes role, `DELETE` (204) removes — each enforcing the membership policies and
  the last-owner 422. `store` invites **by email**: it finds-or-creates the user (a new invitee gets a
  passwordless account), attaches, and sends a queued **`ProjectInvitation`** mail naming the project, the
  role and who added them: someone without a password gets "Set your password" (a password-reset token, so
  it expires; the link is the SPA's `/reset-password/{token}?email=`), anyone else "Open the project". A
  refused re-add and a role change send nothing. Mail goes through `MAIL_*` (dev: Mailpit on 1025, its UI on
  8025) on the queue `composer dev` runs.
- `/api/tokens` — the signed-in person's own agent tokens (`TokenController`). `index` returns `TokenResource`
  rows (owner block, `expires_at`, `last_used_at`, `projects:[{slug,name,human_sends_to_review}]`,
  `can:{rename,revoke}`), one without projects included; `POST` `{name, description?, password, projects:[slug]}`
  mints one for at least one of the actor's own active projects (422 on `projects` otherwise, the same for an
  unknown one) (the current `password`, as a stolen session must not become a token) and returns `plain_text_token`
  **once**; `PATCH …/{token}` `{name}` renames the agent (audited
  `token.renamed`) and, through `RenameAgentToken`, its earlier chat messages and comments: each comment's
  owner is touched and told in one `ProjectChanged` per project, each changed chat in one `ChatChanged`;
  `DELETE …/{token}` (204) revokes it on every project.
- `/api/projects/{project:slug}/tokens` — the project's agent tokens (not under `scopeBindings()`: `{token}`
  binds by id; for `PATCH` and `DELETE` the controller verifies it is on the project → 404 otherwise). `index`
  returns `TokenResource` rows with `human_sends_to_review` on this project instead of `projects`, and
  `can:{rename,revoke,remove,configure}`, scoped to the actor's reach, plus `meta:{can_link}`; it creates none:
  `PUT …/{token}` links one of
  the actor's own tokens (idempotent: one already linked keeps its setting); `PATCH …/{token}`
  `{human_sends_to_review}` sets it for this project; `DELETE …/{token}` (204) takes the token off this project.
- `/api/projects/{project:slug}/roadmaps` — index (the chosen first, then oldest; constant-query,
  `meta.can_create`), `POST` (201), `GET`/`PATCH`/`DELETE …/roadmaps/{roadmap}` (`{name, description}`;
  delete 204). `{roadmap}` binds within the project. **The roadmap row** (`RoadmapResource`, hydrated by
  `Roadmap::scopeWithRow()` / `loadRow()`) carries `chosen`, `created_by_name`, `comment_count`,
  `milestones` (each `{id, roadmap_id, position, title, description, target_date (Y-m-d), reached, reached_at,
  comment_count, …}`, in order) and `can:{update,delete,choose}`; every roadmap write answers it as `data`. `PUT
  …/{roadmap}/chosen` marks it chosen and answers the one it unmarked as `roadmaps`; `DELETE …/chosen`
  unmarks it. Milestones: `POST …/roadmaps/{roadmap}/milestones` (appended; 201), `PUT …/milestones/order
  {ids}` (every milestone of the roadmap, each once, else 422 on `ids`; tells only the ones that moved), and
  `PATCH`/`DELETE /api/projects/{project:slug}/milestones/{milestone}` (the PATCH also takes `reached: bool`:
  true stamps `reached_at`, keeping an earlier stamp, false clears it; refused on create): **a milestone is addressed under its
  project** (bound through `Project::milestones()`, has-many-through), so its comment thread needs no
  roadmap in the URL. Writes answer `{data: milestone, roadmap: row}` (delete and order: `{roadmap: row}`).
  Comments: `…/roadmaps/{roadmap}/comments` and `…/milestones/{milestone}/comments`, as the story comments,
  answering `roadmap: row` where those answer `story: row`. The writes live in `ManagesRoadmaps`
  (authorise, write, tell), shared with the agent twins; comments and choosing are session-only.
- `GET /api/milestones` (`api.milestones.upcoming`) — the Overview's list: every milestone not yet reached
  on the chosen roadmap of each active project whose roadmaps the viewer may see (`viewRoadmaps`; an admin
  every active project), past due and undated too: dated earliest first, then undated, by position:
  `{id, title, target_date, overdue, roadmap:{id,name}, project:{slug,name}}` (`overdue`: dated before
  today). A reached milestone leaves it. Session-only.
- `GET /api/whoami` — identity + `auth:session` marker, `colour_mode` and `theme`; the agent whoami adds
  `human_sends_to_review`. `PUT /api/colour-mode` (`{colour_mode: light|dark}`) and `PUT /api/theme`
  (`{theme: original|2027}`), both session-only, save the person's setting on their account
  (`users.colour_mode`, default `light`; `users.theme`, default `original`; independent of each other) and
  answer the whoami shape.
- `GET /api/users` — every account by name for admins (`UserPolicy::viewAny`, 403 otherwise):
  `{id, name, email, is_admin, projects_count, created_at, can:{delete}}`, never a secret; `can.delete` is
  false on the last admin. `DELETE /api/users/{user}` (204) deletes an account (see "Deleting a user").
  No agent route.
- `GET /api/audit-events` — the latest 500 audit events, newest first, for admins
  (`AuditEventPolicy::viewAny`, 403 otherwise): `{id, action, actor_id, actor:{id,name}|null, actor_kind,
  token_id, subject_type, subject_id, subject_name, project:{id,slug,name}|null, details, created_at}`.
  `actor` is null once that user is gone; `subject_name` is the user's name for a user subject that still
  exists, else null. Nothing writes or deletes events. No agent route.
- `GET /api/installation` — the brand, `{palette, logo, code, licence, can:{update}}`, for anyone signed in. `PATCH` (admin)
  `{palette}` replaces the whole palette (`{}` resets; unknown colours and non-hex values 422). `POST
  /api/installation/logo` (admin, multipart `logo`: JPEG, PNG or WebP up to `limits.image_max_mb`; 201) stores a new logo,
  `DELETE` (admin) removes it; both answer the brand. **`GET /api/installation/logo` is public** (outside
  the session group: the sign-in page shows it), 404 without a logo, `Cache-Control: public, immutable`;
  its URL is versioned by the file (`?v=`), so a new logo is a new URL. No agent route.
- `POST /api/installation/code` (anyone signed in) answers the installation with its installation code, made
  the first time; `code` in `GET /api/installation` is null until then, and the shell never carries it. `PUT
  /api/installation/license` `{code, date}` (anyone signed in) stores a licence: 422 on `code` when it is not signed
  for this installation and date, or has expired. `DELETE /api/installation/license` (admin). All answer the
  installation, `license:{active, expires_on}` included. No agent route.

**Agent API** (`auth:sanctum` + `authvia:token`, under `/api/agent/v1/*`; **versioned**: the unversioned
`/api/agent/*` paths are gone, no alias, and the hub CLI talks to `v1`): full CRUD for stories,
sprints, and submissions, each mirroring the human controllers' authorization (owner's live role,
`project.visible` → 404, `authorize()` on writes) but with blanket project-wide reads and lean
payloads (no `can` blocks). **Every agent row is a Resource** in `App\Http\Resources\Agent` (`StoryResource`,
`StoryDetailResource`, `SprintResource`, `SprintDetailResource`, `WorkPackageResource`, the comment and
repository resources; requests use `SubmissionResource`), its fields listed one by one, the same in a list,
on its own and after a write; `tests/Feature/Api/Agent/AgentShapeTest` pins them. Agent submission edits and triage endpoints are identical to the human
ones (same requests, same trait); the one extra power is hard delete (product owner). **No approve, close or story-accept route**
(all human-only) and no vote route. Comments, lean `{id, body, author, created_at, edited}` and newest
first: agents read a request's (`GET …/submissions/{submission}/comments`; no write) and read and add a
story's and a sprint's (`GET`/`POST …/stories/{story}/comments` and `…/sprints/{sprint}/comments`, written as the token's human, touching the story and
telling the project). Every agent request read and the agent story read carry `comment_count`; agent sprint writes share
the human requests, so starting a sprint and `done` are rejected 422.
- **Agent reads embed references, never bodies; lists embed nothing.** An agent reads a sprint or a
  story many times per session and every byte lands in its context window, so a single read names
  its related items in one line each and the item lives on its own resource. The sprint read carries
  `work_packages` as `{id, title, status, assignee_id, story}`; the story read carries `sprint` as
  `{slug, status}` (the shown sprint, as the dashboard row; null in the backlog and for a
  stakeholder) and `submissions` as `{id, type, title, status}`. The text of a work package is read on
  `GET .../work-packages/{id}`. A new agent read follows the same rule: references on `show`,
  nothing embedded on `index`. (Request #127: an absent collection read as an empty one.)
- **Roadmaps.** Agent: `GET`/`POST …/roadmaps`, `GET`/`PATCH`/`DELETE …/roadmaps/{roadmap}`, `POST
  …/roadmaps/{roadmap}/milestones`, `PUT …/milestones/order {ids}`, `PATCH`/`DELETE …/milestones/{milestone}`:
  the human routes' writes (`ManagesRoadmaps`) and policies, so the agent writes what its human may write in
  the dashboard. The row (`Agent\RoadmapResource`) embeds its milestones (`Agent\MilestoneResource`), as the
  story asked for them together; it is lean (`project_id`, no `can`, no `created_by_name`). The same
  envelopes as the human surface (`{data}`; milestone writes `{data, roadmap}`, delete and order
  `{roadmap}`). No choose route and no comment routes: those stay in the dashboard.
- **Chat.** Agent: `GET /api/agent/v1/projects/{p}/chat` (the project's one chat: what anyone but this
  agent posted since its read mark, or since the token was made when it has none; the mark moves to the last
  message fetched; `?all=1` the whole chat, its own included, oldest first) and `POST …/chat` (a report, under
  the agent's token name with its owner as `author`). An agent's read tells nobody: read state is per reader.
  People (any member; `project.visible` 404s the rest, an archived project refuses a post): `GET
  /api/projects/{p}/chat` (the whole chat, oldest first; it becomes read by the viewer), `GET …/chat/unread`
  (`{unread}`, the header's pill), `POST …/chat` and `DELETE …/chat` (`{through: message id}`, 204). A message is `{id, sender, author:{id,name}|null, agent,
  body, created_at}` (`agent`: the token name when an agent wrote it), body at most 4000 characters.
- **Agent work packages** mirror the human routes, plus a project-wide `GET
  /api/agent/v1/projects/{p}/work-packages` (`?assignee=me`, `?status=open,in_progress`; ordered by sprint
  slug, then position). This is how an agent finds its human's work. Payloads are lean and carry the
  sprint and story slugs. Comments: list and add (no delete). `GET`/`PUT /api/agent/v1/projects/{p}/module-tags`
  read (any member) and replace (product owner) the module tags; `GET …/repositories` reads the repositories (any member; no agent write); `GET`/`PUT …/definition-of-done` read
  (any member) and replace (product owner, developer) the Definition of Done, which the sprint show
  carries too.
- An out-of-scope token is refused with **403** by `project.scope` on every agent route. A non-visible
  project is 404.

`docs/agent-api.md` is the integration contract.

## Hub plugin and CLI (`plugins/hub`)

The agent-side client of the Agent API, shipped as a Claude Code plugin: a CLI
(`python3 plugins/hub/bin/hub <resource> <action> [options]`) plus skills that teach agents to use
it, and a commit script (`bin/commit`). Experimental — this repo uses it to develop the hub through the hub (see CLAUDE.md, "Dogfooding").

- **Packaging**: this repo is a marketplace (`.claude-plugin/marketplace.json`, name `memrego`)
  listing one plugin, `hub` (`plugins/hub/.claude-plugin/plugin.json`). Install with
  `/plugin marketplace add <path-or-git-url-of-this-repo>`, then `/plugin install hub@memrego`.
  Its name differs from `agile`/`agl`, so they install side by side. The marketplace was once named
  `central-planning`: an install as `hub@central-planning` no longer updates; remove that marketplace
  and plugin, then add and install again. `test_skills.py` keeps the old name out of the plugin.
- **Skills** (`plugins/hub/skills/*/SKILL.md`, invoked as `hub:<name>`), one per capability, not per
  endpoint — every skill description sits in the agent's context, so few broad skills beat many narrow
  ones; the per-endpoint mapping lives in the CLI:
  - `setup` — check-only: the three variables set (names, never values), `.env` gitignored, `whoami`
    works and the token's scope includes the project; claiming work needs a project role (admins too).
    The human sets the config.
  - `requests` — submissions: list, file, edit, triage (`attach`/`detach`/`decline`/`reopen`/`done`; proposed,
    not done unasked).
  - `backlog` — stories (with the status transition table; `done` is the product owner's accept) and
    sprints (dates required; goal and dates fixed once approved; no criteria, the Definition of Done
    instead), roadmaps with their milestones (by id; choosing one stays in the dashboard), and how long a sprint
    takes to build (measured here, raw data in `docs/estimating.md`); approving,
    accepting and closing are human-only. A finished sprint goes to `review` by the
    agent only when `whoami` says `human_sends_to_review: false`; otherwise the agent reports and stops.
  - `work` — the work-package loop, one at a time and updated as the work happens (the sprint's
    progress bar follows it; no catching up in a batch): `--mine`, claim, `in_progress`, `done` (naming
    who did it when nobody holds it), hand back; splitting stories into work packages linked with `--story`, tagged with
    `--module` and `--repo`, with a description and checklist; comments; the module tags; `repositories list`;
    the project's one chat (`chat read` each turn: what anyone but this agent posted; `chat post` the
    progress; questions go to comments).
  - `commit` — runs `bin/commit` with the message given, or else the running sprint's slug (`sprints
    list`; none or several: ask). Only when the human asks.
  Skills call the CLI only as `python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" ...` (Claude Code substitutes the
  variable when the skill loads). Each carries its own exit-code table with the agent's next step.
- `tests/test_skills.py` runs **every CLI call written in a skill** through the real parser (fake
  opener), so a skill can't teach a command or option the CLI lacks. It also checks the manifests,
  the skill set, frontmatter, the exit-code tables, that no skill hardcodes the CLI path, and that a skill
  telling the agent to set `review` also covers `human_sends_to_review`.
- **`bin/commit <message>`** replaces the agile plugin's commit, so every hub project commits the same
  way. From anywhere in the repo: sets the root `version.json` (when there is one) to `X.Y.Z.<UTC
  yyyymmddhhmmss>` (other keys kept; no `X.Y.Z` → warning, left alone), `git add -A`, commits as
  `[YYYY-MM-DD HH:MM:SS] - <message>` (UTC, the same instant as the version) with no trailers. Never
  pushes. Exit 1 no message or no repo, 2 staging, 3 commit (nothing to commit included).
  `tests/test_commit.py` runs it against throwaway git repos.

- **Python 3.9+, stdlib only**, so it runs in any agent repo whatever its stack; agents call it as a
  command, never import it. Package layout: `hub/core.py` (config, `urllib` HTTP, errors, exit codes),
  `hub/cli.py` (argparse wiring, output contract), one module per resource in `hub/resources/`
  (`whoami`, `submissions`, `stories`, `sprints`, `work_packages` → `work-packages`, `chat`, `module_tags` → `module-tags`, `repositories`,
  `definition_of_done` → `definition-of-done`, `roadmaps`, `milestones`), each registering its
  own actions.
- **Config**: `AGILE_AGENTIC_API_URL`, `AGILE_AGENTIC_ACCESS_TOKEN`, `AGILE_AGENTIC_PROJECT` — environment
  first, then `.env` in the **working directory** (no walk up to the repo root). `--project` overrides
  per call. The token has a third place: the user's `~/.config/memrego/credentials` (`$XDG_CONFIG_HOME`
  respected), one line per hub, its URL and the token; only a line for exactly the configured URL is used, the last one,
  so a token never goes to another hub, whatever a repo's `.env` says. `hub:setup` checks its mode is 600. The `.env` parser is hand-rolled: `KEY=value`, `export`, quotes, comments only.
  The URL must be `https`; plain `http` is refused (exit 6, before any request carries the token) except
  for `localhost`, `127.0.0.1` and `::1`.
- **Output contract**: success → API JSON on stdout, exit 0 (204 prints nothing). Failure → one message
  on stderr and a distinct code: 1 generic/usage, 2 = 401, 3 = 403, 4 = 404, 5 = 422 (each field error on
  its own line), 6 = missing config, 7 = unreachable. The token is scrubbed from every output path.
- **Version check**: every `/api/*` response, a 401 or a 404 included, carries `X-Hub-Plugin-Version`: the
  plugin version this server ships (`plugins/hub/.claude-plugin/plugin.json`, read into config
  `hub.plugin_version`; global middleware `ReportHubPluginVersion`, as the security headers). It exists for
  the CLI: when the agent API moved to `/api/agent/v1`, an old plugin got only 404s and nothing said why.
  The CLI reads its own version from its `plugin.json` (`core.plugin_version`), and after every command,
  success or failure, warns on stderr when it is older (numeric `x.y.z` compare; no header or an
  unreadable version says nothing), naming `claude plugin marketplace update memrego && claude plugin update
  hub@memrego`. The command still runs and keeps its exit code. **Bump the plugin version** whenever the CLI
  or the agent API it calls changes, or older installs are never told.
- **Bodies come from named options only** (no raw JSON). Only the options given are sent, so `update`
  is a partial PATCH. `--new-slug` renames. Sprint `--start`/`--end` send `start_date`/`end_date`
  (`YYYY-MM-DD`; both required on create). Sprint `--story` replaces the whole list on update;
  `--move` (0.16.0) sends `move: true`, confirming stories taken out of another proposed sprint;
  sprints have no criteria options (`sprints show` returns the Definition of Done). Story `--criterion` (repeatable)
  sends the acceptance criteria as a list in order, replacing it on update; `--no-criteria` clears it
  (0.5.0; older CLIs sent text, which the API still splits). `definition-of-done set --item … | --none`
  replaces the Definition of Done as `module-tags set` does the tags. `stories list` takes `--status` and `--search`, as
  `submissions list` does. `work-packages assign --me` calls `whoami`
  first for the user id; `work-packages update --no-story` sends `story: null`; `--item`/`--done-item` build the
  checklist in the order given (replacing it on update), `--no-description`/`--no-checklist`/`--no-module`
  clear, and `--done-by-me`/`--assignee` send `assignee_id` with `--status done`. Enum values are not checked client-side — the API's 422 is the source of truth.
- **`routes.json` is the CLI↔API contract**: one entry per agent route (method, Laravel URI, example
  argv). `tests/test_manifest.py` runs every example against a fake opener and asserts it hits that route,
  and that every CLI command appears in an example. `tests/Feature/AgentCliRouteManifestTest.php` matches
  the file against the live route table on method + URI (agent routes are mostly unnamed). Adding an agent
  route without a CLI command, or the reverse, fails a test.
- Tests: `python3 -m unittest discover plugins/hub/tests` — a fake opener, no network. Nothing tests the
  CLI against a real server yet; that is a manual smoke run.
- Gaps: no way to clear a sprint's stories (an empty list is not exposed); long text goes
  through shell quoting (no read-from-file option).

## Live updates (push)

The dashboard updates by push, not polling. **Reverb** (`laravel/reverb`, Pusher protocol) is the
websocket server; `composer dev` starts it (Reverb registers itself as a dev command). No Redis: Reverb's
scaling stays off (one Reverb process).

- **One private channel per user, `user.{id}`** (`routes/channels.php`): only that user may join. A
  user's role differs per project, so a shared project channel would leak (a stakeholder must not hear
  sprint or work package changes); the server picks the recipients per change instead. Channel auth is
  `POST /api/broadcasting/auth` (`bootstrap/app.php` `withBroadcasting`, middleware `api`,
  `auth:sanctum`, `authvia:session`): humans with a session only, agent tokens get 403.
- **Allowed origins.** Reverb accepts a websocket only when the `Origin` header's host matches
  `reverb.apps.apps.0.allowed_origins` (Reverb's `Str::is`, so `*` wildcards work): env
  `REVERB_ALLOWED_ORIGINS`, comma-separated, or, unset or empty, the host of `APP_URL`. Never `*`. Opening
  the dashboard on another host (`127.0.0.1` when `APP_URL` says `localhost`) leaves it without live
  updates until that host is listed. Reverb reads it at start: restart it after a change.
- **A moved request is told twice**, `ProjectChanged::sendMoved($request, $from, $to)`: the source's members
  hear it is gone (`deleted`, so their store drops the row), the target's that it arrived (`created`). Each is
  gated on its project, not on the request: after the move the request's own `view` would shut out the
  source's members. The one exception to one notification per call: a member of both projects hears both.
- **Each write endpoint sends its own notification**, once, after its saves:
  `ProjectChanged::send($project, $sprint, $movedStories, $requests)`. It lists the items it changed, the
  root first; lists and collections are flattened and an item listed twice counts once. Pass each model
  as it was saved or deleted: whether it was created (`wasRecentlyCreated`), deleted (`! exists`) or had
  its status changed (`wasChanged`) is read at once, for the messages. **The save does not wait for the
  push**: after the surrounding transaction commits, `send` queues `App\Jobs\SendProjectChanged` with the
  changes (whole models, no `SerializesModels`, so a deleted item still gates who hears it) and the saving
  tab's socket id (`Broadcast::socket()`, read in the request; the job sets it on the event, as `toOthers`
  would). The job works out the recipients and pushes; **a failed push throws, so the queue retries**
  (3 tries, backing off 5 s then 30 s; a retry may repeat a notification already sent to another group),
  and `failed()` logs the last failure as "Live update not sent" (`event`, `project`, `error`). Queuing
  itself never fails the save: a queue that refuses the job (or the `sync` queue, which runs it at once and
  rethrows) is caught and logged as "Live update not queued". A moved request queues one job per project;
  `sendRemoved` (one user) and `ChatChanged` still push from the request. Production needs the queue
  worker running (as for the queued emails); tests run the queue `sync`. No observer, hook or middleware sends anything: a write that does not call
  `send` tells nobody (`EveryWriteTellsTest` pins what each endpoint tells).
- **A notification that waited more than a day is dropped.** Everything queued (`SendProjectChanged`, and the
  emails `SprintReadyForReview` and `ProjectInvitation`) carries the job middleware `App\Jobs\Middleware\DropWhenStale`:
  when a worker gets to one queued more than 24 hours ago, it is not sent, not logged and not a failed job; a
  worker that was down does not send weeks of old news at once. The age counts from when it was queued
  (`createdAt` in the payload, kept by a retry); younger ones retry as above. Not `retryUntil()`, which replaces
  `tries` and records each drop as a failure. So an invitation is lost when the worker is down for a day: that
  person uses Forgot password. A new queued class needs the middleware (`StaleNotificationTest` fails without it).
- **The project is an item too** (`type: project`, by slug): editing it, its Definition of Done or module
  tags, archiving and creating it tell it. Its members are part of it: adding, re-roling and removing a
  member touch the project and tell it (then any work packages released), so everyone's project row and
  roster follow and a newcomer, now a member, fetches it. A removed member no longer sees the project, so
  `ProjectChanged::sendRemoved($project, $user)` tells them alone that it is deleted for them.
- **`ProjectChanged`** (`app/Events`, `ShouldBroadcastNow`, as `project.changed`) goes to `user.{id}` of
  every project member and admin, with only the items the API would show them (the same `view` policies;
  a work package is gated by its sprint, so stakeholders get none, a milestone by its roadmap, and no
  notification when nothing is visible). Users who see the same items share one broadcast. The payload says
  what changed, never the item: `{ project, messages, changes: [{ type
  (project|sprint|story|work_package|request|roadmap|milestone), id, deleted, updated_at, slug | sprint,
  story | roadmap }] }`. `messages` are the event log's readable lines
  (`LiveMessages`: same-type changes that read the same are told together, "2 requests moved to done";
  a line naming one request carries its number, "Request #12 "Login" edited"; being chosen reads as a
  roadmap's status, "Roadmap "Plan A" chosen" / "no longer chosen").
- The send skips the tab that made the change (`toOthers`, the `X-Socket-ID` header: it has the
  response) and **never fails the write**: a push from the request (`sendRemoved`, `ChatChanged`) goes
  through `App\Support\LiveUpdate::send($event)`, which catches a failure and logs a warning "Live update
  not sent" with the event name and the error; the queued `ProjectChanged` push retries instead (above).
  Gotcha: a pending broadcast sends when it is destroyed, so `broadcast()` must die inside that `try`
  (never return the pending broadcast from it). Other unhandled errors are logged by Laravel's default
  exception handler (`withExceptions` adds nothing).
- **A chat has its own event, `ChatChanged`** (`chat.changed`, `{ project }`): a message posted tells every
  member of the project, each on their `user.{id}` channel; a person's read tells only them (their other tabs'
  pill), and only when something new to them became read; an agent's read tells nobody. It is deliberately
  not a `ProjectChanged`, so a chat message never reaches the event feed or the tray; it shows as the pill
  on the header's chat icon. Same `toOthers` and `LiveUpdate::send` rules.
- **Sprint ready for review** (the `SendSprintToReview` action, reached from both sprint update
  endpoints): product owners in the app see it pushed like any
  change; the others get `SprintReadyForReview` by email (queued). In the app = an open connection on
  their own channel, asked of Reverb's channel API once the change commits (`App\Live\Presence`); a push
  server that cannot be asked counts nobody as online, so the notice falls back to email.
- **Tests** broadcast to `null` (`phpunit.xml`). A test that authorises a channel switches to `reverb`
  with test keys and registers `routes/channels.php` again (the channels were registered on `null` at
  boot). Event recipients are asserted on `broadcastOn()` with `Event::fake([ProjectChanged::class])`.
- **Setup, locally.** `php artisan reverb:install` writes the `REVERB_*` and `VITE_REVERB_*` values to
  `.env` (answer no to enabling broadcasting: `routes/channels.php` exists), then `composer dev`.
- **Setup, production (Forge).** Two addresses: Reverb listens privately (`REVERB_SERVER_HOST`/`PORT`,
  default `0.0.0.0:8080`); the browser and Laravel reach it publicly (`REVERB_HOST`/`PORT`/`SCHEME`).
  1. **Reverb on its own host.** Enabling Reverb on the site in Forge runs the `reverb:start` daemon and adds
     an Nginx server block for `ws.memrego.devilsberg.com` proxying to 8080 (do not also add a daemon or a
     proxy by hand: two Reverbs fight over 8080). DNS: `ws` as an A record, or a CNAME whose target ends in a
     dot (`memrego.devilsberg.com.`): without it the provider appends the domain again and the name lands
     on another server. Then a Let's Encrypt certificate for `ws.…` (its own; after DNS points right).
  2. **`.env`, by hand** (never `reverb:install` on production: it adds only missing keys, with localhost
     values, and rewrites config files): `BROADCAST_CONNECTION=reverb`, random `REVERB_APP_ID`/`KEY`/`SECRET`
     (the id and secret stay on the server; the browser gets only the key), `REVERB_HOST=ws.memrego.devilsberg.com`,
     `REVERB_PORT=443`, `REVERB_SCHEME=https`, and the `VITE_REVERB_*` lines copying them
     (`VITE_REVERB_PORT="${REVERB_PORT}"`, …), not values of their own.
  3. **Deploy with `npm run build`** after every change to those values: they are baked into the SPA, and a
     build without them never connects (the event feed says Offline, "not set up"). Then `config:cache`, `reverb:restart`,
     `queue:restart`; a queue worker sends the review emails.
  4. **Check.** The built `app-*.js` carries `VITE_REVERB_HOST`/`PORT`/`SCHEME` (`ws.…`, `443`, `https`); a
     websocket request to `https://ws.…/app/<anything>` over HTTP/1.1 answers `101` with
     `X-Powered-By: Laravel Reverb`; an edit by an agent shows in the header's event feed without a reload.
- **Dependency note:** Reverb (1.12) requires `guzzlehttp/psr7` 2, which pins Guzzle to 7; nothing in the
  app calls Guzzle directly.

## Dashboard SPA

`resources/dashboard/`, organised by feature. `app.js` (the entry), `test-setup.js` and
`test-find.js` are the only files at the root:

- **`modules/<feature>/`** — `projects` (overview, project layout and dashboard, project form and
  switcher), `requests` (incl. votes), `stories`, `comments` (the one comment thread: of a story, a request, a sprint,
  a roadmap, a milestone or a work package), `roadmaps`, `sprints` (incl. work packages and the accept
  flow), `settings` (members, tokens, Definition of Done). Each holds its `views/`, `components/` and
  `stores/` as needed plus its own helpers (`storyStatus.js`, `sprintStatus.js`, `submissionStatus.js`);
  tests sit in `__tests__/` beside the files they test. A module may import another module's store or
  component (a sprint's stories, the story picker on a request).
- **`shared/`** — only what is not one feature's: the transport (`api.js`), `router.js`, the shell
  (`App.vue`, `components/AppHeader`, `AccountMenu`), the shared parts (next list), and helpers (`dates`, `text` (incl. `DELETED_USER`, `writtenBy`), `fold`, `roles`, `live` (live updates, below), `session`: `sessionRef`, a value remembered for the browser session, in memory when storage is blocked). Rule: something goes in `shared/` when no
  single feature owns it; anything named after a feature lives in that feature's module.

**Shared parts: use these, never write a second copy.**
- **`PopUp`** — every window over the page (dialogs, pickers, the lightbox, confirmations). `title` (the
  heading and accessible name; `heading: false` hides it), `role`, `@close`. Escape, the X and a click outside
  ask to close; with several open, Escape reaches only the top one (`openPopUps.js`). A class or
  `data-dialog` lands on the window itself.
- **`ConfirmDialog`** — a `PopUp` asking yes or no; its default slot holds extra input, such as a password.
- **`TabStrip`** — a row of tabs (`tabs`: `{ key, label, count? }`, `v-model` the key). `tabs.js`
  `detailsAndComments(item)` gives the two tabs of a dialog on an item with comments.
- **`Pager`** with `paging.js` `pageOf(rows, page)` — ten rows a page of a list held whole, "11–20 of 23" and
  Previous / Next only where there is somewhere to go. **`search.js` `useSearch`** — the search box beside it
  (300 ms after typing, or at once).
- **`menu.js` `useMenu`** — a header menu's open and close: the project switcher, the account menu, the bell.
- **`refusal.js`** — what the server said when it refused a save: `refusedFields(e)` per field,
  `refusalText(e, fallback)` in one sentence. No component reads `ApiError.body` itself.
- **`ListEditor`** — an ordered text list edited in place (the Definition of Done, acceptance criteria).
- One form per thing, whoever opens it: **`SprintForm`** (`modules/sprints`), **`StoryForm`**
  (`modules/stories`), and `NewPasswordFields` (`modules/auth`). A form is only the form: the caller puts it
  in a `PopUp` or in the page and closes it on `saved` or `cancel`.

Data flows through one helper, `shared/api.js`: `apiGet` plus `apiSend`/`apiPost`/
`apiPatch`/`apiDelete` (CSRF-primed writes). Non-2xx throws `ApiError(message, status, body)` so views
render error states and inline 422s. Every data view follows: loading → (error+retry | empty | content).
Every API path with a slug or id in it is built with the `apiPath` tag (`apiPath\`/api/projects/${slug}/stories\``):
each interpolated value is one `encodeURIComponent`-ed segment, and a `.`/`..` segment throws, so a crafted
slug can never change the route. `under(base)\`/${id}\`` extends a path `apiPath` built. A source-scan test
(`__tests__/encoded-api-paths.spec.js`) fails on any untagged `/api` template literal.
**Auth module (`modules/auth`).** Every auth screen sits in `AuthCard` (the logo over one narrow centred card: the installation's when set, 96px high at its own width, else Memrego's, `.list-page--narrow`; the logo `src` is bound as a string so Vite does not import it from the source tree). The auth store asks `/api/whoami` once on boot (`checked`), signs in,
answers the challenge, signs out, and drives reset and 2FA setup — all through `api.js`. The **guard**
(`guard.js`, installed in `app.js`) awaits the boot before any screen: a signed-out visitor goes to
`login?redirect=<asked path>`, a signed-in user is kept off the `meta.public` screens. `api.js`
`onAuthLost` fires on any 401/419 after boot: the store forgets the user and the guard sends them to sign
in from where they were. Logging out reloads on `/login` (`leave.js`) so no store keeps the last user's
data. Components read the user from the auth store (`useAuthStore().user`), never from the page.

**State layer — Pinia stores** (each module's `stores/`, registered via `createPinia()` in
`app.js`). A store is the single source of truth for its entity so every consumer stays in sync with no
refetch; `api.js` stays the transport and the resource's `can`/`meta` are preserved, never re-derived.
**Every store is an options store** (`state`/`getters`/`actions`; the auth and live events stores too),
and **every component keeps its own state in one `reactive` `state` object** and reads the stores
through computed, never a copy; DOM handles are `useTemplateRef`, never `ref()`. Both are pinned by
`resources/dashboard/__tests__/one-reactive-state.spec.js`, which reads the source files (story 61).
The **projects store** (`modules/projects/stores/projects.js`) is an options store like the requests
store (below): every project the user sees, once, by id, loaded once at sign-in (`App`); `items`
(name-sorted), `find(slug)`, `findById(id)`; `apply`/`remove` the only writers; `create`, `update`,
`saveDefinitionOfDone`, `saveModuleTags`, `fetchOne` apply what comes back. `take(change)` handles a
project change **whatever project is open**: `App` hands it every pushed change, a deleted project
(the viewer was removed) leaves the list, any other is fetched unless that version is held. The
Overview, the switcher, the project layout and Settings read it, so a change shows everywhere; the
Definition of Done and module tags read the project row when read-only. Getters `active` and
`archived` split `items`: the Overview and the switcher list the active ones, the archived page the rest.

The **members store** (`modules/settings/stores/members.js`) is an options store too: the open
project's roster once, by id (`items` name-sorted), with `canManage` and `assignableRoles`; another
project replaces it; `invite` and `destroy` apply. Members are part of the project, so a project change
makes the project layout reload a held roster silently. The **agent tokens** store (`stores/tokens.js`)
is an options store of the same shape: the open project's tokens once, by id (`items` in create order,
`find`), with `canLink`; another project replaces it; `link` applies, `unlink` (off this project) and `revoke` (the whole token) remove.
The **own tokens** store (`modules/tokens/stores/ownTokens.js`) holds the signed-in person's tokens with their
`projects`: it loads on every visit, and each write resets the project's tokens store, so the tab loads again.
`create` hands back the plaintext once (never kept). No push (a token is its owner's).

**The requests store (`modules/requests/stores/submissions.js`) is the new data layer**, piloted on
requests (story 63) and followed by stories (66), sprints (67) and work packages (68); projects follow. It is a Pinia **options store**
(`state`/`getters`/`actions`, as in crew-craft planner), the form every store takes as its type is
reworked: the structure keeps writes in actions, there is no `ref`/`reactive` choice to get wrong, and
`$reset()` clears it on a project switch. No shared builder: each type's store is written out.
- It holds **the open project's requests, each once, by id** (`project`, `byId`). `load(slug)` runs once
  when the project is selected (`ProjectDetail`); another slug replaces the rows, and a load for a
  project no longer selected is dropped.
- **Rows come in one way, `apply(row)`, and leave one way, `remove(id)`**: from the load, every write's
  response (`create`, `update`, `attachStory`, `detachStory`, `decline`, `reopen`, `markDone`, `addImage`,
  `removeImage`; `removeMany` removes) and the request a notification names (`take`, below). An older
  version never overwrites a newer one (`updated_at`); the same version is taken again (fresh image links).
- **Everything else is a getter**: `items` (newest first), `find(id)`, `forStory(storyId)` (grouped once,
  so a story list counts cheaply), `newRequests`, and `numbers` (the dashboard's request tiles). No
  component fetches, copies or patches requests: `SubmissionList` filters and pages `items`, the deep
  link and `SubmissionForm` read `find(id)`, `RequestPicker` lists `newRequests`, the story page lists
  `forStory`, `StoryList` counts it.
- It also holds **the requests page's state**: the open request (`openId`, set from `?request=` by
  `ProjectRequests`; `open(id)` also closes the last one's dialog and image), the open dialog (`dialog`:
  `new`, `edit`, `story`, `move`, `delete`; `show()`), the lightbox image (`viewing`; `view()`), the
  bulk-delete selection (`selecting`, `chosen`; `startSelecting`, `choose`, `deleteChosen`) and the last
  failed action (`failure`; `fail()`). A dialog's draft (what is typed, busy, field errors) stays in the
  dialog as one `reactive` `state`, so closing it discards the draft. The lightbox is controlled: it shows
  the `index` it is given and asks for another with `view`.
- `load(slug, { silent: true })` reloads them all on a resync only.

**The stories store (`modules/stories/stores/stories.js`)** is built the same way, and the requests
store is its reference: the open project's stories once, by id (`project`, `byId`), loaded once by
`ProjectDetail`; `apply`/`remove` the only writers; `take(event)` for a story notification (fetch that
one story by its slug unless the same `updated_at` is held; `deleted` removes); a response for a project
no longer selected is dropped.
- Every story response is `{data: row, requests?}` (see REST API): `write()` applies the row and hands
  `requests` to the requests store's `apply`, so accepting or moving a story shows its requests' new
  status in the writer's tab at once. Writes: `create`, `update` (also a status move or a restore),
  `accept`, `archive` (the API's delete), `plan`; `fetchOne(slug)` for a story the
  store does not hold. Calls take the story slug only: the store knows its project.
- **The trail** (`trail: {project, slugs, at}`, set by `follow`): opening a story from `StoryList` records
  the list's filtered, searched and ordered slugs (every page, not only the shown one) and the story;
  `aroundOnTrail(project, slug)` is `{previous, next}` (each null at that end), undefined when the story is
  not the trail's `at` (opened any other way). In memory, not in the URL; only the list and the story page's
  previous and next controls (a `list-foot` at the bottom of the page, under the tab panels) set it.
- Getters: `items` (by slug, as the API lists them), `find(id)`, `findBySlug(slug)`. `StoryList`,
  `StoryPicker` (requests) and `SprintForm` read `items`; the story page reads `findBySlug`; none of them
  loads the list.
- The story pages' state: the open story (`openSlug`; `open()` also closes the last one's dialog), the open
  dialog (`dialog`: `new`, `edit`, `sprint`, `archive`; `show()`) and the last failed action (`failure`;
  `fail()`). A dialog closes with `show(null)` once its write is applied; its draft stays in the
  dialog as one `reactive` `state`.
- **The comments store (`modules/comments/stores/comments.js`)** holds the open thread's comments
  (`project`, `type` `story|request|sprint|roadmap|milestone|work_package`, `key` the slug or id, `byId`; newest first by id);
  opening another thread replaces them, so **one thread is open at a time**. `add`/`edit`/`remove` apply the
  comment and hand the returned owner (`story`, `request`, `sprint`, `roadmap` or `work_package`, with its new `comment_count`) to its
  store, so no count is kept by hand. The owner version a write returned is kept (`version`; a milestone's is
  read from the roadmap row); `CommentThread` reloads the comments (`load(…, { reload: true })`) when
  its `version` prop (the owner row's `updated_at`) moves to another version: someone else added, edited or
  deleted a comment.

**The sprints store (`modules/sprints/stores/sprints.js`)** is built the same way: the open project's
sprints once, by id, loaded once by `ProjectDetail` for who sees sprints; `apply`/`remove` the only
writers; `take` for a sprint notification. A row names its stories by id; the sprint
page reads them from the stories store.
- Every sprint response is `{data: row, stories, requests}`: `write()` applies the row and hands the stories
  and requests to their stores, so approving, cancelling, closing or changing the stories shows them all
  current in the writer's tab. Writes: `create`, `update` (also a plain status move), `approve`, `unapprove`,
  `cancel`, `close`; `fetchOne(slug)` for a sprint (or its stories) not held yet. Calls take the sprint slug only.
- Getters: `items` (by slug), `find(id)`, `findBySlug(slug)`. `SprintList` and `StorySprintPicker` read
  `items`; the sprint page `findBySlug`; none of them loads the list.
- The sprint pages' state: the open dialog (`dialog`: `new` (plan a sprint),
  `header`/`goal`/`risks` (the field edited in place), `cancel`, `close`; `show()`) and the last failed
  action (`failure`; shown in the sign-off dialog while it is open, else by the actions).

**The roadmaps store (`modules/roadmaps/stores/roadmaps.js`)** is built the same way: the open project's
roadmaps once, by id, each row with its milestones inside, loaded once by `ProjectDetail` with
`can.view_roadmaps`; `apply`/`remove` the only writers. Getters `items` (the chosen first, then oldest),
`chosen`, `find(id)`, `findMilestone(id)`. Writes: `create`, `update`, `destroy`, `choose`, `unchoose`,
`addMilestone`, `updateMilestone`, `removeMilestone`, `moveMilestone(id, -1)` (sends the whole order); a
milestone write applies the roadmap row it answers. `take` fetches the roadmap of a changed roadmap or
milestone unless that version is held (a deleted roadmap is removed). Gotcha: a milestone change does not
move its roadmap's `updated_at`, so an older fetch of the same roadmap version is not refused. It also holds
the page state: `openId` (from `?roadmap=`), `dialog` (`new`, `edit`, `delete`, `{ milestone: id | null }`)
and `failure`.

**The work packages store (`modules/sprints/stores/workPackages.js`)** holds the open project's work
packages once, by id, but is **not loaded with the project**: a sprint's work packages load once
(`load(project, sprint)`, `loads[sprint]`), when the sprint page or a story page whose story runs in that
sprint first needs them; nothing reloads them but a resync. Getters: `forSprint(sprintId)` (position
order), `find(id)`, `loaded(sprintSlug)`; `canCreate[sprintSlug]` from the
index's meta. Every write (`create`, `update`, `assign`, `destroy`) applies the work package and hands
the sprint row to the sprints store (its counts). `take` fetches a changed work package (with its
sprint) only when its sprint's work packages are held. It also holds the open work package dialog
(`dialog`: `{ id }` to read and edit one, `{ id: null, story }` to add one; `show()`).

**The chat store (`modules/chat/stores/chat.js`)** holds the open project's one chat: `unread` (how many
messages are new to the viewer, from `GET …/chat/unread`, for the header) and, while the chat page is open,
its messages (`timeline`, oldest first). The project layout loads the count with the other stores and hands
it `live.js`'s `onChat` events: `take` reads the chat again while it is open, else recounts; a resync does the
same. Opening the chat reads it, so the count drops to 0.

The **agent-token** plaintext is returned once on create; the store keeps only metadata and hands the
secret to the component for a single ephemeral reveal.

**Live updates — by push (`shared/live.js`).** `App.vue` opens one Echo connection (Reverb, `pusher-js`)
while someone is signed in and listens on that user's private channel `user.{id}` for `.project.changed`.
The project layout calls **`useLive(projectSlug, refresh)`**; a notification for that project calls
`refresh(notification)`. After a dropped connection comes back every listener (the `onChat` ones too) gets `{ resync: true }`
once (nothing was pushed while it was gone). **Any connected that went away is a drop**, a plain
reconnect too (a phone waking goes connected, connecting, connected), and **a tab shown again after being
hidden resyncs once** while connected (else its reconnect does): phones suspend the socket in the
background and pusher-js can still say connected. The connection's state goes to
`onLiveConnection` handlers, each change once: `{ status: connecting | connected | offline, reason,
reconnected }`; offline says why (`unconfigured`: no `VITE_REVERB_APP_KEY`/`HOST` in the build, so no
Echo is made at all; `unavailable`: Echo's `failed`; `dropped`), and a connecting after a drop says
`dropped` too. `App.vue` hands it to the `liveEvents` store (`connection`, with `reconnectedAt`). `api.js` sends the socket id as
`X-Socket-ID` on every write (`setSocketIdProvider`), so the tab that made a change does not hear it back
(it has the write's response); the same user's other tabs do. Who listens:
- **The project layout (`ProjectDetail`) is the only listener.** It hands each change, in order, to its
  store's `take` (requests, stories, sprints, work packages, roadmaps): a changed item is fetched and applied
  unless the store holds it at that `updated_at`, a deleted one removed without a fetch. The first change
  is fetched with what moved along with it (a sprint brings its stories and their requests, a story its
  requests, a work package its sprint row), so the later ones are already held and are not fetched again. No
  list reloads; the dashboard's numbers reload once (silently, until the projects module moves). On a
  resync every store reloads silently (`load(…, { silent: true })`: never flags loading, keeps the rows on
  failure), the work packages of each sprint held too.
- **Pages only read the stores**: lists, the sprint page and the story page follow their rows, so an
  open item stays open and a half-typed edit keeps its text (a field's draft is copied when its edit
  starts, never refreshed under it). Two changes in the same second can cross (`updated_at` has second
  precision): accepted.

**Event log and changed marks (`modules/live`).** `App.vue` feeds every pushed change into the
`liveEvents` store (memory only: a reload starts empty, sign-out clears it). A line is a notification's
`messages` (written on the server), linked by `eventLink` to the page that shows its first item (a
deleted item leads to its list). The store also marks changed items not interacted with yet, by project and key
(`request:{id}`, `story:{slug}`, `sprint:{slug}`, `wp:{id}`, `roadmap:{id}`, `milestone:{id}`; a work package
change also marks its sprint and remembers its story; a milestone change marks its roadmap, and both lead to
`roadmaps?roadmap=<id>`). **Interacted with** = any click in the item's row, or opening its page (sprint
and story pages clear their own mark; a request opens through `?request=`, so a link counts too, or
unfolds on its story's page). A deleted
item loses its mark. Interacting with a request also drops its lines from the log (a deleted request's line
stays). The feed then keeps showing the event it showed (its position follows), else the nearest one, and the
bell's list steps back a page when its page empties.
- **`EventFeed.vue`** (in the header, before the account menu): one line with the latest event (time,
  text, linked), its position ("1/3") and up/down steps (the switcher's chevrons cut in two). Lines wrap
  (in the line and the bell's list): nothing is cut off. **The connection state** shows as a `.badge` first
  in the line (Offline, Reconnecting, or Reconnected for 5 seconds; the reason in its title) and as the
  first row of the bell's list ("Live updates are offline: the connection dropped."); nothing while it
  first connects or is up. The bell itself carries no offline mark. When the
  header has no room (`@container (max-width: 14rem)`) only a bell shows, opening the latest five with
  paging. A new event jumps to the newest and flashes once (`.event-feed--flash`, three pulses of
  `--pale-oak`). Inside a project only its own changes show; on the Overview all of them.
- **Counter pills**: the project menu's Requests, Stories, Sprints and Roadmaps tabs carry `.badge--count` with the
  number of changed items of that kind not interacted with yet (work packages count through their
  sprint); at 0 it goes. Requests and stories count only what their list shows by default (active): a story
  gone to done or archived could never be clicked, so the pill would never drop.
- **Changed rows** get `.row--changed` (a `--pale-oak` tint, its border the full colour) until interacted
  with: requests, stories, sprints and roadmaps in their lists. On the sprint page a story's head is tinted while
  its fold is closed and one of its work packages changed; open, the mark sits on the work package until
  its row is clicked. **How a changed work package row looks is still open** (plain rows drop the tint).

- **Shell (`App.vue`)** — no sidebar. The shell is only the frame: it loads the projects store once
  someone is signed in (the store de-dupes with Overview's), and renders a `<router-view>` keyed by
  `$route.params.slug ?? $route.path`. Moving to another project remounts, but the project layout stays
  mounted across its own pages.
- **Header row (`AppHeader.vue`)** — every page renders it itself; the project layout and the Overview do.
  - **One calm row** (flex, wrapping), ruled underneath: the logo (32px, links to `/`), the
    `ProjectSwitcher`, the default slot, and on the right the `EventFeed` (live updates) beside the
    `AccountMenu`; that user area takes the leftover width. The default slot takes the
    page's **visually hidden** `h1` (`.visually-hidden`, since the switcher already names the place) and,
    in a project, the project menu (`.tabs.tabs--header`). Under 40rem the menu wraps onto its own row
    and scrolls sideways within itself.
  - A `role` prop (the viewer's role on the current project, null elsewhere) is handed to the account menu.
- **`ChatButton.vue`** (`modules/chat`, in the header between the event feed and the account menu, in a
  project only) — the entrance to the project's chat (`/projects/:slug/chat`), for every member. A
  `.badge--count` pill counts the messages new to the viewer.
- **Chat page (`ChatPage.vue`, `/projects/:slug/chat`, no menu item)** — the project's one timeline, each
  message headed by its sender ("You", a person's name, or "<agent> for <person>"; "A former member" once
  the account is gone) and time, with an input and Send at the bottom. There is no agent picker. Leaving
  closes the chat. With `can.clear_chat` and something to clear, a delete icon opens a `ConfirmDialog` with a date, which
  says how many messages go before it removes them.
- **`AccountMenu.vue`** — a round icon button (`aria-label="Account"`, `aria-expanded`) opening the
  switcher's panel anchored right: the user's name and email, "<Role> on this project" inside a project,
  "Set up two-factor" while 2FA is off, **Dark mode** (a `menuitemcheckbox` drawn as a toggle; the auth store's
  `setColourMode`, saved on the account; `App.vue` puts the user's `colour_mode` on the root element, light
  when signed out), the theme as a radio group (`role="group"` under a "Theme" label) of two `menuitemradio` items, **Original** and **Memrego 2027**
  (the auth store's `setTheme`; picking the current one sends nothing; `App.vue` puts `theme` on the root
  element, `original` when signed out), "Account" (`/account`), "Change password" (`/password`), "Users" (`/users`) and "Audit log" (`/audit`) for an admin, Log out (auth store, then a reload
  on `/login`) and "Delete my account" (behind `ConfirmDialog`, with a password field in its default slot;
  the auth store's `deleteAccount(password)`, then the same reload; a wrong password keeps the dialog open
  with the error, any other refusal such as the last admin's shows in the reopened panel). Escape closes and refocuses the button; an outside
  `mousedown` closes it (listener only while open). It replaced the "name + Log out" pair and the role
  badge beside the project name.
  - The header owns the create-only `ProjectModal`, opened by the switcher's `add` event (admins only,
    gated on `user.is_admin`).
  - The logo is the installation's when an admin set one (the installation store), else Memrego's, a **bound** `:src`, so Vite serves it from `/public` instead of importing it.
- **`ProjectSwitcher.vue`** — the project selector: a button naming the current project (else
  "Overview") beside up/down chevrons, in the menu's understated type (`.project-switcher__button`
  shares `.tabs__tab`'s rule, weighted like the active item), `aria-label="Change project (current:
  <name>)"`. It opens a menu, `aria-haspopup="menu"` with `aria-expanded`.
  - The panel is a `.card` on the opaque `--surface-solid` with `role="menu"`, listing "Overview" (to `/`)
    first, then the store's active projects (name-sorted; archived ones are left out, but the button
    still names an archived project you are on), as `menuitem` buttons. The current entry carries
    `aria-current="true"` (the Overview when off-project).
    Admins get "+ Add project" last.
  - It opens with focus on the current entry. ArrowUp/Down move focus with wrap-around, Escape closes
    and refocuses the button, and picking pushes `/projects/<slug>`.
  - An outside-`mousedown` listener is registered only while the panel is open. Item refs are rebuilt
    `onBeforeUpdate`, so a store change never leaves a stale element in the focus order.
- **Overview** — its hidden "Projects" `h1` sits in the header slot. Below the header, in the same
  `.list-page` column as every other page (inside `.with-aside`), with an **Upcoming milestones** card in the
  right-hand column beside it when any is not yet reached; under 64rem, where it would go under the cards,
  **Projects | Milestones** tabs above both show one at a time (Projects first)
  (`GET /api/milestones` through the `upcomingMilestones` store in `modules/roadmaps`, reloaded on opening
  the Overview): one row per milestone, earliest first and undated last, its title over its date (if any) and
  project name, a past-due one with a "Past due" `badge--alarm`, linking
  to the project's roadmap (`roadmaps?roadmap=<id>`). The main column is a flat two-column card grid (one on a phone) of the
  visible active projects, under a **Filter projects** search box that narrows them by name as you type (case
  ignored; "No projects match." when none does), **busiest first**: most open requests plus open stories (`counts.requests +
  counts.stories`; sprints do not count), ties by name
  on the shared `.card`: name, slug, description, then where the project stands from the row's `counts`
  ("2 requests · 3 stories · 1 sprint", active ones) and a thin progress bar of the running sprints'
  work (`work`), on every card, also an empty one, with the claimed work pulsing. Opening the Overview
  refetches the rows behind the cards (`load({ force: true })`; "Loading" shows only before the first
  load), so the numbers are fresh without a push for every count. The grid ends in one **Archived** card
  ("2 projects") when the viewer can see any archived project; no menu item leads there.
- **Archived projects (`/archived`, `ArchivedProjects.vue`)** — the store's archived projects as rows in a
  `.list-page` card, each linking to its project (deep links keep working) with **Reactivate** for whoever
  may (`can.reactivate`: product owner, admin). Archiving is the project's `status` (the settings
  form, or an admin's `DELETE`), so reactivating is a `PATCH` back to `active`; no endpoint of its
  own. The project then leaves the list and joins the Overview.
- **An archived project's pages** are read only: the project layout shows a `.page-bar` under the menu
  (an Archived badge, "This project is archived and read only.", Reactivate for `can.reactivate`), and every
  write control is hidden by its `can` flag (the comment boxes by the project's `can.comment`, voting by
  the request's `can.vote`, linking a request on the story page by the project's `can.update`). When the
  project's status changes (here or pushed) the layout reloads every store silently, as on a resync, so
  every row's `can` block follows.
- **Installation (`/installation`, `modules/installation`)** — the admin's brand page, reached from the
  account menu (beside Users). The installation store (options store) starts from the shell's
  `#installation`, so the header and `AuthCard` show the logo before anyone signs in; the page loads it
  again for `can`. Every write applies the answer and rewrites `<style id="brand">` (removed when the
  palette is empty), so the admin's tab changes at once. The page: the logo (Upload logo; Remove logo
  behind `ConfirmDialog`) and the four colours as rows, named for what they paint (Text, Highlight, Danger button, Primary button; the stored token names stay), each Default or Set with a native colour picker
  (a default shows the page's computed colour) and Reset; Reset all and Save send the whole palette.
  Below them, the licence: "Licensed through", "Expired on" or "No licence", and for an admin Remove
  licence behind `ConfirmDialog`. Without `can.update` it reads only.
- **Licence bar (`LicenseBar.vue`, `modules/installation`, in `App.vue` above `<main>`)** — while someone
  is signed in and the store's `unlicensed` (`license.active === false`; no reminder while unknown), a
  `.notice-bar` says the installation has no licence, or when it expired, and that it is 10 euro a year.
  Get a licence opens a dialog: the installation code (asked for then, so the server makes it the first
  time), **Buy a licence** (a new tab at `https://memrego.eu/buy-licence?code=<installation code>&callback=<this
  hub>/licence`, `license.js`) and **I have a code**, which opens `LicenseForm.vue` (licence code and licence
  date, today by default; a refusal shows the server's message). The answer updates the store, so the bar
  goes at once.
- **Licence return (`/licence`, `LicenseReturn.vue`, `modules/installation`)** — the callback address of the
  purchase page: the website sends the buyer's browser to
  `<callback>?licence_code=<103 characters>&licence_date=<YYYY-MM-DD>`. It is the browser that returns, not a
  call from the website's server, so it works for a hub on a private network. Opening the address changes
  nothing by itself: once signed in (the guard brings a signed-out buyer back here after signing in) the page
  submits `LicenseForm` with what it was given, the same `PUT` as typing it. It then says through when the
  installation is licensed, or shows why it was refused in the filled-in form.
- **Users (`/users`, `modules/users`)** — the admin's page, reached from the account menu: the users
  store (an options store, loaded each time the page opens; accounts are not pushed) as rows in a
  `.list-page` card, each with email, project count and "Admin", and Delete behind `ConfirmDialog` where
  `can.delete` allows it. The deleted user leaves the list; deleting your own account reloads on
  `/login`; a refusal shows under the list.
- **Audit log (`/audit`, `modules/audit`)** — the admin's page, reached from the account menu: the audit
  store (an options store, read only, loaded each time the page opens; events are not pushed) as rows,
  each in words (`token.minted` reads 'Minted token "laptop"'; an unknown action reads as itself), with
  who did it ("Console", "Deleted user", or a name, plus "via token #n" for a token), the project and the
  local date and time.
- **Project layout (`ProjectDetail.vue`)** — a nested route. `/projects/:slug` renders `AppHeader` with
  the project's hidden `h1` and the project menu in the default slot and passes the viewer's `role` to it
  (for the account menu). The header row shows on loading and no-access too, with an empty slot. The
  menu is a `.tabs` row of `router-link`s: Dashboard, Requests, Stories, Sprints, Roadmaps, Settings.
  Below the header sits a `<router-view>` keyed by path. Every child route names its menu item in `meta.menu`, which drives `tabs__tab--active` and
  `aria-current="page"`. Story and sprint detail carry `stories`/`sprints`, so a detail page lights its
  list's item.
  - The project loads once: from the store, else `fetchOne` on a cold deep-link.
  - **Selecting a project loads its data once** (request #42), side by side: the requests, the stories,
    with `can.view_sprints` the sprints and with `can.view_roadmaps` the roadmaps. The pages
    read these stores and never fetch their list again on open; each store skips what it already holds.
    Pushed changes keep them current (see "Live updates").
  - **It is tracked by id, not slug.** A slug rename replaces the store entry before the URL changes, so
    a slug lookup would briefly find nothing, show "No access" and unmount the form mid-save.
  - Child pages get the project via `provide('project')`. A non-visible project shows "No access" with
    no menu on every child route.
  - **What each role sees** follows the project's `can` block, never role strings in the SPA: Sprints
    needs `can.view_sprints`, Roadmaps `can.view_roadmaps`. Product owners, developers and admins see
    every item; a **stakeholder** sees Dashboard, Requests, Stories, Roadmaps and Settings (read-only), and no
    sprint anywhere: no sprint tile or running-sprint panel (the sprints are never loaded), no Sprint fact
    on a story. A hidden page opened by URL is replaced by the project dashboard before it mounts, so it
    never fetches what the API refuses (`SprintPolicy::viewSprints`, 403 for stakeholders, agent API too).
  - Child routes:
    - `''` → `ProjectDashboard` (below).
    - `requests` → `ProjectRequests`: a fold-out list page (below).
    - `stories` → `ProjectStories`; `sprints` → `ProjectSprints` (below).
    - `roadmaps` → `ProjectRoadmaps` (below).
    - `settings` → `ProjectSettings`.
    - `stories/:storySlug` → `StoryPage`; `sprints/:sprintSlug` → `SprintDetail`.
  - The old `config.dashboard_sections` ordering machinery was removed. Goals, priorities, description and repo are no longer shown in the header; they are edited on
    Settings.
- **Dashboard (`ProjectDashboard.vue`)** — numbers first, all getters over the stores the project loaded
  (the requests store's `numbers`, the stories' backlog, the sprints' waiting), so a change shows at
  once: four white `.stat--tile` links (requests to decide → `requests?status=new`, requests in progress, backlog →
  `stories?status=backlog`, sprints waiting → `sprints`). A tile is `.stat--attention` only when its count
  is above zero and the viewer decides it (`can_triage` / `can_decide`). Below them the running sprint is a
  `.card` panel (not a link): name, status, dates and days left, "Open sprint", two progress tiles with
  thin bars (work packages done, with the claimed ones pulsing; stories accepted, "n ready for
  acceptance") and "Stories in this sprint":
  each story a `.row--link` to its page, its title at body weight and cut at two lines (`.row__clamp`),
  and a line saying where it stands: "Ready for acceptance" (all its work packages done; `.row--ready`,
  listed first), "x of y work packages done · n in progress", "No work packages", or "Accepted" (last).
  No running sprint, no panel.
- **`ProjectForm.vue`** — the project form, shared by both callers, capped to `--article-max`
  (`.form--readable`). Null `project` = create (free slug that auto-follows the name, Cancel emits
  `cancel`). A project = edit (slug read-only behind an edit icon, no Cancel). It edits all fields. Writes go through the projects store and emit `created`/`saved`. A viewer without
  `can.update` gets a read-only rendering.
  - **`ProjectModal.vue`** is the create-only "Add project" dialog around it.
  - **`ProjectSettings.vue`** is the Settings page, in the same centred column as the list pages
    (`.list-page`): a `Project | Definition of Done | Module tags | Repositories | Authorisation | Agent
    tokens` tab bar ("Saved." sits beside the Save button, in `ProjectForm` and `DefinitionOfDone`), and a `router.replace` to `/projects/<new>/settings` on a slug
    rename. `DefinitionOfDone.vue` edits the list in the shared `ListEditor` (text rows with Remove, "Add
    item"; empty rows dropped on Save by `keptItems`) through the projects store's `saveDefinitionOfDone`
    (PUT); without `can.edit_definition_of_done` (a stakeholder) it is a read-only list. `Repositories.vue` lists the repositories and, for a product owner, adds, edits and removes them (behind `ConfirmDialog`), through the projects store. `ModuleTags.vue` edits the module tags the same way (`saveModuleTags`; trimmed, empty and
    repeated tags dropped).
- **`ProjectMembers.vue`** (Authorisation tab) — the roster from the members store as rows
  (name, email, role pill), driven by the response's `can`/`meta` hints: a remove icon (`can.remove`) behind
  the shared `ConfirmDialog`, and "Invite member" (`can_manage`) opening a modal (email, optional name, role)
  that says a new person sets a password via "Forgot password". `assignable_roles` constrains the role
  picker so a PO is never offered `product-owner`. Read-only for developers/stakeholders. Mutations reflect
  in place; the last-owner 422 surfaces inline.
- **`Account.vue`** (`/account`, `modules/tokens`, from the account menu) — the signed-in person's own agent
  tokens, each with its projects: "A human developer sends the sprint to review" per project, remove from a
  project, add to another (a select of their active projects), rename in place, and revoke on every project;
  "New token" opens `NewTokenDialog.vue` (the agent's name, explained as how the agent shows up; description
  optional; its projects; the password). After create `NewTokenSecret.vue` shows the plaintext once, as the
  shell commands that store it in the CLI's token file and the lines for a repo's `.env`, held in the page's `state` (never in store state).
- **`ProjectTokens.vue`** (Agent tokens tab) — the project's tokens, with "Remove from this project"
  (`can.remove`); an admin also revokes someone else's token as a whole. It creates none: "Add
  one of your tokens" (`meta.can_link`) opens a modal with the viewer's own tokens that are not on the project
  yet, and points to the account page.
- Both pages use one `TokenRow.vue` (name, owner, dates, the inline rename form) and the wording in
  `modules/tokens/text.js`; removing and revoking go through the shared `ConfirmDialog`.
- **Fold-out list page** (Requests) — one centred column (`.list-page`, max 48rem)
  with no side panel. A row is a button with `aria-expanded`; clicking it emits `select` with its id or
  slug, and clicking the open row emits `select(null)` to fold it closed. So does a click on the open
  body itself (`fold.js` `closesFold`): not on a button, link, field or label in it, not inside a dialog
  opened from it (dialogs render inside the body), and not when the click ended a text selection. It reads the
  click's path as it was at dispatch (`composedPath()`), because a control's own handler may already have
  re-rendered it away (the edit pen swaps the row for a form). The open item is the row's `li`
  as `.fold.fold--open` with a `.fold__body` under the row, sharing a thin `--primary` stripe,
  so they read as one block. The list renders the body itself (`SubmissionDetail`), which does not
  repeat the row's title or pill. The page keeps the open item in the URL (`?request=`); nothing is open
  by default. The Stories and Sprints pages are not fold-outs: their rows link to the story and sprint
  pages.
- **Stories page** (`ProjectStories` + `StoryList`) — one centred column (`.list-page`). The URL query is
  the state (`status`, absent = `active`; `all` = no filter; `q`; `page`); an old link with `?story=` is
  sent on to that story's page. The list reads the project's full `items` from the stories store (loaded once) and filters,
  searches (title, slug, description) and pages by 10 in the browser, ordered by slug, so changing them
  never asks the server; `active` is backlog, shaping and in sprint, as the API reads it. A row shows the title, status pill, and slug, comments and requests on the meta
  line (zeros left out); on a phone the pill drops and the status leads the meta line instead (`.row__status`, small capitals in ink, `mobile.css`), and links to the story page (nothing folds out). Toolbar: status select (`STORY_STATUS_FILTERS`), search (300 ms
  debounce, or Enter / the search button) and a "+" icon button (`add`, labelled "New story") at the far end
  (`.page-bar__end`, `can_create`). Pager as on Requests. The "+" opens `StoryForm`, the one form for writing and
  editing a story (title, description, criteria in the `ListEditor`; a new story also has the slug, which follows the
  title, and starts in the backlog); a created story opens its page.
- **Story page** (`StoryPage`) — the story is the stories store's row (`findBySlug`), so it shows at once
  and every write or notification shows on it; a story the store does not hold yet is fetched once into
  it, and one that cannot be fetched shows "No access". The Requests count waits for the requests store.
  Laid out as the sprint page, in the 48rem column: a breadcrumb
  (Stories / title), the title bar (`.page-bar--title`: title and pen), a quiet line with the status and
  the sprint link ("Not planned" when none; left out for a viewer who sees no sprints); then a tab bar (`.page-bar--tabs`, `data-story-bar`) with **Story | Comments n | Requests
  n** (counts as `.badge--count`; the comment count is the story row's `comment_count`)
  and the actions on the right (Accept, the sprint group, Archive, Restore). The sprint group (`.segmented`,
  `data-sprint`) is a `.btn--label` named after the story's sprint (cut with an ellipsis, full name in the
  title) that opens the sprint page, and beside it, while the story is plannable, a link icon "Change sprint" (not a second pen beside Edit);
  without a sprint only "Add to sprint". The page opens on
  **Story** (the chosen tab is remembered for the session, on every story): one grey card with the description (text) and the criteria (the story's list) as white boxes (`.card--paper`), then the slug and "created … by …". **Comments** is
  `CommentThread` (its own grey card; the tab carries the count). **Requests** lists the linked requests
  from the requests store (`forStory`); a click unfolds one in its row (`SubmissionDetail`, editing and
  triage included where allowed) without leaving the story. The open one is the requests store's `openId`,
  so one at a time; the page clears it on mount and unmount, so it neither inherits nor leaves an open
  request for the requests page. The tabs are `v-show` panels. Under them, when the story was opened from the list, **Previous story** and **Next story**
  (`previous` and `next` icons, a `list-foot`): links along the trail, each disabled at its end.
  A product owner or admin (the project's `role`, from the layout's provided project) links an open
  request from there ("Link a request", `RequestPicker`: the project's new requests, linked through the
  requests store's `attachStory`, so it shows at once); everyone else sees the list read-only. With `can.accept` (the
  story resource carries it) a story in a running or review sprint shows Accept in its toolbar once all its
  work packages are done, the same `StoryAccept` as the sprint page; afterwards it reads Accepted (it loads
  the sprint's work packages into the work packages store only to know that, and shows no Accept until
  they are held). **No work packages on the story page**: they belong to
  the sprint and are worked on the sprint page only. With `can.update`: the pen opens `StoryForm` on the story (a criterion's 422
  shows under the list); "Add to sprint" or the "Change sprint" link icon opens `StorySprintPicker` (proposed and in progress
  sprints; "Plan a new sprint" shows `SprintForm` with name, goal and dates, then plans the story into
  the sprint it proposed; "Back to the backlog" when planned), all through the plan endpoint. A 422 on `move` (the story
  is in another proposed sprint; `sprints/moves.js` `moveRefusal`) opens a `ConfirmDialog` with the API's
  message and Continue | Cancel; Continue sends the same plan with `move: true` (a new sprint is proposed
  once), Cancel changes nothing. `SprintForm` does the same on propose. With `can.delete`: Archive opens
  `StoryArchiveDialog` (optional reason, kept as an "Archived: …" comment; the requests stay linked); an
  archived story offers Restore (back to the backlog; a failure shows as the store's `failure`). The dialogs
  open and close through the stories store's `dialog`.
- **Roadmaps page** (`modules/roadmaps`: `ProjectRoadmaps`, `RoadmapDetail`, `RoadmapDialog`,
  `MilestoneDialog`) — a fold-out list page like Requests, on the roadmaps store; the open roadmap is
  `?roadmap=` (opening it marks it seen; a deleted one leaves the URL). A row: the name, a "Chosen" pill, and
  "n milestones · n comments". The "+" (`meta.can_create`) opens `RoadmapDialog` (name, description); a new
  roadmap opens. The body: who wrote it, the description, the actions (Choose / Unchoose for `can.choose`,
  edit, and delete behind `ConfirmDialog`), then **Milestones n | Comments n** as `v-if` tabs (one thread at a
  time). Milestones: rows by target date, undated last (ties in the API's `position` order), with the target date (`dayDate`, with the year), "Reached (<day>)" once
  reached, and comment count; the
  title opens `MilestoneDialog` (**Details**: title, description, a date input and, on a saved one, a
  **Reached** field (a checkbox sent as `reached` with the Save; a milestone is not a to-do item, so its
  row carries no checkbox), a 422 under its field, read-only without `can.update`; **Comments n** on a
  saved one, for every viewer); remove (`ConfirmDialog`) and "Add milestone" for `can.update`. The
  dashboard does not reorder milestones; the order endpoint stays for agents.
- **Comment threads** — `modules/comments`: `CommentThread.vue` (props `slug`, `type` `story|request|sprint|roadmap|milestone|work_package`,
  `owner` slug or id (a work package: `<sprint slug>/<id>`), `version` the owner row's `updated_at`, `canComment` where
  the project's own `can.comment` is not the rule), backed by the comments store. On the story
  page's Comments tab, at the end of the request detail, and on the Comments tab of a sprint, a roadmap, a milestone and a work package. Comments read oldest first (the store keeps the
  API's newest-first order) with who wrote it (`writtenBy`, `shared/text.js`: the person, or "<agent> for
  <person>", as in chat) and short date, edit and delete as icon buttons gated on each
  comment's `can` (delete behind `ConfirmDialog`), inline edit, and the add box at the bottom.
- **Sprints page** (`ProjectSprints` + `SprintList`) — one centred column (`.list-page`) with one tab per state (`.tabs`:
  Proposed / Running / Ready for review / Recent, each with its count) and a name search that applies to
  every tab; both work on the project's sprints in the store, so switching and searching never call the
  server. The shown tab is the one picked, else Running when something runs. A "+"
  (`add`, "Plan a new sprint", `meta.can_create`) opens `SprintForm`, the one form for planning and editing a sprint (`fields` says which parts show; here name, goal, dates starting on
  today in the viewer's timezone (`dates.js` `today`), optional
  backlog, shaping and ready stories as checkboxes, each with its status pill; slug from the name) and then opens the new sprint's page. Each
  sprint is a card that links to its sprint page (nothing folds out, nothing loads on a click): the
  name, then a grey meta line led by the slug (`.row__slug`, as the sprint page's line under its title), dates and a short count (stories, or "2 of 7 done" work packages once started) with the status
  pill, the goal on a line of its own (`.row > .prose`; a `.checklist` or `.field__error` in a row does the same) and, for a running sprint, a thin moving progress
  line (`.progress--live.progress--thin`) with the claimed work packages
  (`work_packages_in_progress_count`) as its pulsing part. An old link with `?sprint=` is sent on to that
  sprint's page.
- **Story progress in a sprint** (`storyStatus.js` `storyProgress`, used by the sprint backlog):
  Done once accepted, Ready when all its work packages are done, else "x of y done", or "No work
  packages" — never "In sprint", which says nothing inside a sprint. **Accept always checks first**
  (`AcceptanceChecklist`: the criteria and Definition of Done ticks, in `AcceptStoryDialog` or in the
  sign-off dialog's row; "Accept … as done?" in the dialog when both are empty).
- **Sprint vocabulary** (`sprintStatus.js`, shared by the list, the panel, the page and the dashboard):
  statuses read as gates — proposed, **running**, **ready for review**, done, cancelled — and
  the status pill is the one place the stage shows. Approve plan moves a proposed
  sprint straight to running. The verbs are
  Approve plan, Take back approval, Sign off (close), Send back, Cancel sprint and Accept (a story); nothing says "Close".
- **Sprint page** — `SprintDetail` (`modules/sprints/views/`), built around what a sprint is, in the
  backlog's 48rem column (`.list-page`). It shows at once from the sprints store; only the show payload
  carries the stories and the Definition of Done, so it is fetched once when the store
  lacks it (a list row), and until then the backlog tab says it is loading. Top down: a breadcrumb (Sprints / name); the title bar
  (`.page-bar--title`: only the name and its pen at the far end); a quiet line with the date range and
  the stage ("5 Oct – 9 Oct · Running"; no pill, stepper, day count, countdown or time bar); then a tab bar
  (`.page-bar--tabs`, `data-sprint-bar`): **Sprint backlog | Details | Comments n** on the left (the page opens on
  the sprint backlog; the chosen tab is remembered for the session, on every sprint) and the actions on the right, "Saved." beside them. The
  tabs are `v-show` panels, but Comments is `v-if`: one thread is open at a time, and a work package opened
  from the backlog shows its own. **Sprint backlog**: for a done sprint the **Increment** card (Delivered: the
  stories it kept, the accepted ones; and "Signed off by … on …"), then `SprintBacklog`. **Details** (`data-sprint-facts`):
  one grey card holding the goal and the risks as white boxes (`.card--paper`), each with its own pen.
  Every pen opens `SprintForm` in place on only its part (`header` is the name and the dates). The
  **Definition of Done is not on the sprint page**: it is the project's, edited in Settings and checked in
  the Accept dialog.
  - **Actions** follow phase and `can`: Approve plan (proposed, `can.approve`, primary); Sign off
    (started, `can.close`, primary only in review); Send back (review, `can.update`); Take back approval
    (running, `can.approve`, no story done; behind a `ConfirmDialog`, the store's `unapprove` dialog);
    Cancel sprint (proposed/running, `can.cancel`, through `SprintCancelDialog`: a `ConfirmDialog`
    listing each story with Back to the backlog | Archive radios, nothing preselected; "Yes, cancel it"
    waits (`confirmDisabled`) until every story has a choice). A stakeholder sees
    none. Every write goes through the sprints store, so the list follows without a reload.
  - **Edit in place**: the header has **one pen for the name and both dates** (the header reads name,
    date range, status pill, pen); the goal and the risks each carry their own pen (`can.update`). Each is
    edited where it is shown, with Cancel and Save and a 422 under the field; a save sends only what may
    change (once the sprint runs the header form shows the dates disabled and saves only the name). Once the sprint runs the goal's pen
    shows disabled, labelled "(fixed once the sprint runs)" (the API locks goal and dates); an empty date is left out, since the API refuses to clear one. "Saved."
    shows in the actions row.
  - **`SprintBacklog`** (the sprint's work packages from the work packages store, loaded by the page): a centred
    list column (`.list-page`, so a row's left and right stay connected). Every story is **folded** to its
    head (its title, its slug under it) at first; the head (`.row--link`, also Enter/Space) opens it and closes the one open before, and
    closes it again; Accept inside the head does not fold. The open story is remembered for the session
    per sprint, so Details and back keep it. The body stays in the DOM (`v-show`). The head
    has nothing to edit: the title at body weight (`.row__main`), Accept when ready, and a same-width
    progress pill (`storyProgress`, `.badge--fixed`) last. The body is two tabs (`.tabs`, in a
    `.title-row` with the "+" beside them): **Details** (first: the description and criteria read-only,
    plus Open story; the sprint links to the same story records, so a story is edited only on its own
    page) and **Work packages** (selected at first, with its count, paged ten at a time in the browser
    with the requests' foot; an add row at the end, `meta.can_create`, opens the dialog).
    A "+" at the top of the backlog adds a work package linked to a chosen story or loose. Work packages
    with no story (or a story no longer in the sprint) form "Not linked to a story". Each work package is a
    **`WorkPackageRow`**: its title (a `button.row__title` that opens the dialog) and "#id · status · assignee ·
    module · ticked/items · n comments" (the id as `.row__slug`, to name it to an agent), then two joined groups (`.row__end`): the words
    (Start / Done / Reopen, Claim / Release, as `can` says: Start and Claim only in a running sprint; a done
    work package offers neither Claim nor Release) and the
    icons (delete through `ConfirmDialog`; on a proposed sprint (`planning`) a link icon reveals the story
    select to move it); on a phone each group wraps whole. No pen: a work package is edited in its dialog.
  - The row names the repository when the project has several. The dialog has a repository select when it has any: required for new work, preselected when there is one, optional on older work that has none.
  - **`WorkPackageDialog`** (mockup `mockups/work-package.html`): the shared modal, opened by the store's
    `dialog` from a row's title or any add; a saved one's meta line starts with its `#id`. **Details**: title, description, the story (new only), the
    module (the project's tags; a removed tag still shows) and the checklist (tick, edit, move up, remove,
    "Add item"; empty items dropped), saved together with Save. A product owner (`can.reassign`) also picks
    the assignee from the project's developers and product owners (the members store); on a done work
    package there is no Unassigned. Without `can.update` it reads only. **Comments n** (existing ones only):
    the shared `CommentThread`, the add box for `can.comment`.
  - **Accept**: a story is **ready** (`storyStatus.js` `isReady`) when it is `in_sprint` and all its work
    packages are done (none counts). With `canAccept` (started sprint and `can.close`) it gets
    `StoryAccept`, the Accept flow of the sprint backlog and the story page: a plain Accept that opens
    `AcceptStoryDialog` around `AcceptanceChecklist` (the story's acceptance criteria, then the
    Definition of Done, as checkboxes, with **Tick all** under both lists, as it ticks both, when there is more than one box
    (disabled once all are ticked; each box can still be unticked); `v-model:complete` true once all are ticked, at once when both
    lists are empty, so the dialog is then a plain confirmation; `v-model:ticks` carries which boxes are
    ticked, sent with the accept for the server to record). The accepted story shows Done in place.
  - **Sign off** closes the sprint (no body). When a story would go back to the backlog it first opens
    `SprintCloseDialog` (the store's `close` dialog), which holds the whole decision in one dialog: it
    lists the stories not accepted, each with **Back to the backlog** (the stories store's `plan` with no
    sprint; at once, no second confirmation) and, when ready, **Accept**, which unfolds the same
    `AcceptanceChecklist` in the row (`.row--ready` marks the open row; Not yet folds it; Accept enabled
    once all is ticked, and with nothing to tick it accepts on the click). A refusal shows in the row. An
    accepted or moved story is the stories store's and the sprint's story list follows, so it leaves the
    list; with nothing left ("Every story is accepted") Sign off closes from the same dialog. A refused
    close keeps it open with the error. With every
    story accepted it closes at once, a refusal showing by the actions. A closed sprint leads to the
    sprints overview (`router.push`); on the Sprints page the panel just updates in place. The story form and edit dialog never offer `done` (`storyStatus.js` `ASSIGNABLE`).
- **Requests** — `ProjectRequests` (the page), `SubmissionList`, `SubmissionDetail`, `SubmissionForm`,
  `StoryPicker`, `MoveDialog` and `ImageLightbox`, all on the requests store (above).
  - **Numbers people use.** Every item is named the same way: its identifier in grey mono (`.row__slug`)
    first on the meta line under the title, never in or before the title. A request's identifier is
    `#id` (`requestNumber`, the number the hub CLI and agent API use; global, so not consecutive within
    a project): the list, the request picker and the story page's requests (the detail under a row does
    not repeat it). A
    story's and a sprint's is the whole slug: the stories list, the story page's status line, the sprint
    backlog's groups, a closed sprint's delivered rows, both story pickers, the sprint cards,
    the sprint page and the dashboard's running sprint.
  - **URL is the state.** `ProjectRequests` reads `status` (absent = `active`, the default; `all` = no
    status filter), `type`, `q`, `page` and `request` (the open id) from the query and writes them
    back with `router.replace`, leaving the default status out. A filter change goes back to page 1 and
    keeps the open request.
  - **Layout.** A fold-out list page (above). The open request is the requests store's `openId`, which
    `ProjectRequests` sets from `?request=` (a row click goes through the URL too); a row folds out when it
    is that id. Nothing is pinned: a request outside the current page or filter shows in no row, and an open
    request leaves the list when a change takes it out of the filter (declined under Active).
  - **Loaded once.** The list reads all of the project's requests from the store (loaded once,
    `GET …/submissions`, no filter or page); status (`active` = new and promoted, as the API reads it), type, search (title and
    body) and paging (10 a page) happen in the browser, so changing them never calls the server.
  - **List.** A row shows the title, and the covering story, the comment count and the age
    (`timeAgo`) on the meta line (zeros left out). Its end column (`.row__end` beside `.row__open`) holds one
    pill with its status (`requestPill`: "New"; a bug shows by the pill's danger outline) on the title's
    line and the votes on the meta line: `SubmissionVote` around the shared
    `VoteControl` (up/down arrows and both counts, `aria-pressed` on the viewer's own direction; clicking it again
    withdraws; through the submissions store's `vote`/`withdrawVote`; disabled on a done or declined request and
    while a vote is saving). The row is a `.row--split`, so voting never folds it. Only here: a request unfolded on the story page takes no votes;
    the open request's row drops the age (its detail shows the date). At phone width the pill is hidden
    (`mobile.css`); the votes stay on the meta line.
    The toolbar has the status select (`REQUEST_STATUS_FILTERS`, Active first, All statuses last), the
    type select and a search box (300 ms debounce, or at once with Enter or the search `IconButton`).
    The foot shows "1–10 of 23" with Previous / Next icon buttons, each hidden where there is nowhere to
    go. **Bulk delete** (`meta.can_delete`: product owner or admin, `SubmissionPolicy::deleteMany`): a
    delete icon ("Select requests to delete") turns the rows into checkboxes with Cancel and "Delete N";
    `ConfirmDialog` first, then `POST …/submissions/delete {ids}` (every id must be on the project, or
    422 for the whole batch) and the store's `deleteChosen` drops them. A "+" icon button (`add`, labelled
    "New request") ends the toolbar (`.page-bar__end`, when `can_create`) and opens `SubmissionForm` (its
    submit says Save); a filed request opens. The search box shows the URL's `q`; what is typed meanwhile
    stays in the box (no copy of it in state).
  - **Images.** `SubmissionForm` takes images by its "Add images" picker, a drop on the form (`.modal--drop`
    while dragging) or a paste that carries files; a non-image or one over the installation's `imageMaxMb` is refused before sending.
    Picked images wait as previews and go up one by one (`addImage`, FormData through `apiSend`) once the
    request is saved; a refused upload keeps the form open with the reason, and saving again edits the
    request it already created. A saved image is removed at once, after `ConfirmDialog` (`removeImage`).
    The detail shows them as `.thumbs` under the body; a thumbnail opens `ImageLightbox` over the page (the
    image whole within the screen; previous and next left and right of it, halfway up and disabled at either
    end, and the arrow keys step through the request's images; "Image x of y" under it; Escape, the X or a
    click beside it closes). The lightbox has one fixed size (the overlay's height); the image scales to fit
    inside it (`object-fit: contain`), so nothing moves.
  - **Detail** (the fold body). "filed by <name> · <date>",
    the body, and the decline reason on a declined request, then a centred `.action-group` with the same
    two groups in every state, so no button moves. For a triager (`can.triage`): a label button
    (`.btn--label`) that opens `StoryPicker`, "Story: <title>" (swap or remove the story) or "Add to story";
    then Edit (`edit`, `can.update`; on a done request only for a triager) and Move. **The status is set in the
    form**, for `can.triage`: a select of new, declined (with the optional reason, which the requester sees) and
    done, with Promoted shown but not selectable while the request has it, as that follows the story. Only a
    status changed there is sent, after the text, to the triage endpoints; a story stays attached.
    Someone who cannot triage gets only Edit and Move, and sees "Covered by <story>", or "Shipped with
    <story>" on a done request, and no triage actions. The request's `CommentThread` closes the detail, for every viewer.
  - **`StoryPicker`** lists the project's open stories (backlog, shaping, in sprint) with a search,
    ten a page (client side: the stories load once, "Page x of y" with previous/next under the list,
    hidden when one page holds them; a search covers all and goes back to page 1), and
    attaches the picked one, offers "Create a new story" (`StoryForm` with title and description prefilled from the
    request; creates, then attaches, and back in the list if attaching fails) and, when a story is attached, "Remove from
    story". It closes once the change is saved and stays open with the error otherwise.

Client status mirrors (`storyStatus.js`, `sprintStatus.js`) are UX convenience only — the API is the
authority and rejects illegal moves with 422.

## CSS architecture

Flat one-file-per-concern partials in `resources/css/`, mirroring the CREW-CRAFT planner. `app.css` is
the import manifest plus the app shell; the marketing `devilsberg/` copy is deleted — the dashboard is
self-contained.

- **`base.css` is the only place raw values live**: brand palette + a semantic token layer (`--surface*`,
  `--overlay`, `--ink`, `--muted`, `--border`, `--primary`, `--primary-ink` (go as text), `--neutral`, `--accent`
  (the open fold-out stripe), `--highlight` (a changed row, the drop outline), `--danger`, `--danger-ink`
  (danger as text or an outline), `--success/warning`,
  `--radius*`, `--shadow-*`, and `--font`) plus the one `@font-face`, reset, typography, the link style
  (links take the surrounding ink, never underlined) and `.visually-hidden`. **One typeface: Inter**
  (self-hosted variable woff2 in `public/fonts`, OFL licence beside it); headings differ by size and
  weight only. **Change one token → every consumer restyles.** **Dark mode** is one block there,
  `:root[data-colour-mode="dark"]`: it switches only the semantic tokens (surfaces, ink, lines, shadows,
  `--primary-ink` to pale oak, `--flash` to a dark tint, `color-scheme: dark`), never the brand colours, and
  the page is the brand's pitch black, so an installation's brand still shows. No partial paints with a raw
  colour or a palette colour itself (tests hold it): go as text or a bar is `--primary-ink`, the event log's
  flash `--flash`, the changed row and drop outline `--highlight`. **Themes** are blocks there too:
  `:root[data-theme="2027"]` and `:root[data-theme="2027"][data-colour-mode="dark"]` map the 2027 palette onto
  the same semantic tokens, each setting every colour token so neither the light 2027 block nor the original
  dark block shows through (`ThemeCssTest`). The original theme has no block of its own: it is `:root` and the
  dark block.
- **The generic set** — every style the UI uses comes from these primitive files:
  - `layout.css`: `.page-bar(__title, __end, __fill)` (a toolbar whose controls share one 2.1rem height;
    `__end` pushes a control to the far end, `__fill` takes the room left; `--title` a detail page's title
    bar, the title wrapping and its `__end` button beside the first line; `--tabs` a tab bar with an
    `.action-group` on the right and one line under both, the actions first on a phone; a link in a page
    bar's quiet `.row__meta` line takes the ink), `.breadcrumb`
    (the small line above a detail page's title; the current name cut short with an ellipsis),
    `.list-page(--narrow)` (a centred list column, full width up to 48rem; `--narrow` the auth card's 26rem column),
    `.with-aside(__main, __side, __tabs, --side)` (a centred 48rem main column with an aside in the right-hand space beside it,
    at least 14rem; the left track gives way first, and under 64rem the aside goes under the main column; with
    `__tabs` (a `.tabs` bar, hidden while both fit) only one shows under 64rem, the aside with `--side`), `.columns` (three equal; `--half` two equal; `--wide-first` for text | facts; `--narrow-first` for a
    list that chooses what the wide column shows; one column under 60rem), `.stack(--tight)` (a column with one even gap: 1rem, 0.5rem), `.section-title` (a section's quiet
    uppercase eyebrow), `.title-row`, `.panel-head(__end)`, `.action-group`, `.list-foot`,
    `.prose(--lead)` / `.prose-list`, `.thumbs(__item/__remove)` (a wrapping row of square image tiles), `.notice-bar` (a quiet strip across the top of the page for an installation-wide notice, its button wrapping under the text on a phone). Inside a `.stack` or a `.fold__body` the gap spaces things: a
    `.page-bar` drops its margin, a `.section-title` sits apart from what is above and close to what it heads.
  - `buttons.css`: `.btn` + `--primary/--danger`. No borders, a single solid fill. Filled variants
    brighten on hover; the plain button darkens instead; a disabled one is faded with a not-allowed cursor. `.btn--icon` is a square icon button (use
    `IconButton.vue`, which requires a label and sets `aria-label` + `title`; glyphs come from
    `AppIcon.vue`: edit, delete, remove, archive, search, previous, next, add, link, up, reopen, done). `.btn--label` carries a name on
    one line with an ellipsis.
  - `rows.css`: `.row` (wraps its trailing part under the main part when there is no room) plus `--link`
    (whole row clickable), `--split` (a row with a control of its own: `.row__open` is the button that opens the thing and fills all but the control's room, as buttons cannot nest; a `.row__end` beside it is a column whose first item sits on the title's line and last on the second line), `--selected`, `--add`, `--stack`, `--ready` (ready for its next step), `.fold(--open)`
    / `.fold__body`, `.rows--plain`, `button.row`, `.row__main/__title/__meta/__end/__head` (`__head`: a
    stacked row's title line, its pill at the far end, hidden on a phone; `__clamp`: text cut at two lines
    with an ellipsis, at body weight). A title straight in a row takes
    the room, so trailing pills and buttons line up; `button.row__title` is a title that opens the thing.
  - `badges.css`: a pill is **outlined text with no fill** (filled shapes are buttons); `--count` is a
    count in a tab, tight beside its label, in ink; `--alarm` keeps the danger colour in its outline
    (a past-due milestone). `.badge--fixed` gives a column of pills one
    width (a sprint's story statuses) so they line up.
  - `stats.css`: `.stats` grid, `.stat(__value/__label/__meta)`, `.stat--tile`, `.stat--attention`,
    `.progress(__fill)` (a flex track; each part's width set inline) with `__fill--claimed` (work in
    progress: paler, pulsing), `--live` (a soft sweep) and `--thin` (inside a row); every animation is
    still under `prefers-reduced-motion`. One bar, three places: the overview cards, the dashboard's
    work tile and the sprint cards all show done and claimed the same way.
  - `cards.css`: `.card` (the one panel surface), `__title`, `__slug`, `__description`, `--link`,
    `--paper` (text to read as a white box with the rows' hairline, always on a grey card; it keeps its
    padding on a phone).
  - `modals.css`: `.modal(__…)`, `.modal__list`, `.modal--drop` (files dragged over it), `.modal--image` /
    `.modal__stage` / `.modal__image` / `.modal__caption` (the lightbox), `.tabs` / `.tabs__tab(--active)` (`--header`: the
    project menu, its own row on a phone), `.menu` / `.menu__item(--add, --toggle, --radio)` / `.menu__group` / `.menu__label` (a dropdown panel
    under its button: the project switcher, the account menu; `--toggle` draws a menuitemcheckbox as a switch,
    `--radio` a menuitemradio as a ring with a dot, smaller, closer and muted but the checked one, both from
    `aria-checked`; `.menu__group` keeps a `role="group"` of radios between hairlines, named by its
    `.menu__label` through `aria-labelledby`).
  - `forms.css`: `.field(__label/__input/__select/__error)`, `.field__choices/__choice` (a one-line radio
    group), `.form__actions`, `.form__saved`, `.form--readable`, `.inline-form` (an input with its buttons
    on one line), `.checklist(__item/__text/__add)`, `.secret(__value)` (a code block, `CodeBlock.vue`: commands or a value shown once, with its copy
    button). Error text anywhere is `.field__error`; muted status text anywhere is `.row__meta`.
- **Fits on a phone (360px up), by the primitives:** a row's title takes the room but wraps its trailing
  part under it (`flex: 1 1 12rem`); joined buttons (`.segmented`, on one line when they hold a label button, whose name gives way), a row's trailing groups
  (`.row__end`) and the buttons of an `.action-group` wrap as whole groups; a split actions row (`.form__actions--split`) puts its left part
  above the buttons; a modal never outgrows its overlay; a toolbar's `__fill` control may shrink so its
  button stays beside it; a label button is at most the width of its card; every tab bar fades at the
  right edge when it scrolls sideways and, on a phone, keeps room under its tabs so the scrollbar runs below the active underline (hiding it was worse), and the project menu keeps its active item in view. In the header
  logo, project name (ellipsis) and account share the first row; the menu takes the second.
- **What a row mark means** (nothing else may tint or stripe a row): the thin oak-brown stripe is the
  **open** fold-out item (`.fold--open`); the attention-coloured (rosy copper) stripe is a story **ready
  to accept** (`.row--ready`), the same colour as an attention tile;
  ink border plus stripe is a picker's **selected** choice (`.row--selected`); the oak whisper is the
  **hover** on a clickable row, only on devices that hover; the pale-oak fill with a pale-oak border is
  an item **changed by someone else** not interacted with yet (`.row--changed`, live updates). One filled primary per screen area: a
  per-row action (Accept) is plain. A request's pill says its status only; a bug shows by the pill's
  danger outline. On a phone a list page's rows sit on the page, not inside a panel.
- **Outside the generic set** only: the app shell in `app.css` (`dashboard-shell`, `app-header`,
  `account-menu`, `project-switcher`, `event-feed`; `.app-header__button` is the round icon button the
  account menu, the chat and the event feed's bell share, a count pill on its upper right edge), and one-off widgets with no primitive, each saying why in its file:
  the `vote-control` (`votes.css`), the
  overview's 3/2/1-column grid (`overview.css`, a tier `.columns` lacks). `mobile.css` holds the phone overrides.
- **Convention:** use the bare primitive by default; a modifier or element only for a real visual
  variant; never a class per component, and never a rule that patches a primitive from outside
  (`.my-view .row__title`). A layout fix goes into the primitive. A genuinely new primitive is agreed
  with the product owner first and documented here.
- **Two themes, chosen per person** (light and dark each); the original is the default.
- The original theme is light and neutral. Palette: pitch-black, pale-oak, oak-brown (pale-oak's deep shade),
  rosy-copper, plus sea-green as
  a functional outcome colour. Text is pitch-black (`--ink`); the page is near-white and panels
  (`.card`) a faint grey; rows, modals **and inputs** are white, so an input on a panel reads as an
  input; lines are a light grey (`--border`), never heavy. **Go is brown, no is grey, danger is
  rosy copper:** primary buttons are an oak-brown fill (`--primary`); plain/cancel/decline buttons (and icon
  buttons) are light grey (`--neutral`) with oak-brown text; danger (and the bug pill) rosy copper
  (`--danger`). Go is never orange, so go and danger never look alike. The open fold-out item carries a
  thin oak-brown stripe. Row hover is a whisper of oak (`--surface-hover`). `--success`
  (sea-green) is kept for outcomes only ("Saved."), never for a button. `--muted` is 0.64 ink. Filled
  buttons carry white text (`--ink-inverse`). `paused` keeps a functional amber. The logo is the
  Memrego mark (three rosy-copper leaves meeting in a point, pointing up and to the right, on
  transparent): the header uses `/logo/memrego-logo-256x256.webp`, the login card the 756px one; the
  favicon and apple-touch-icon are the website's (`memrego-website/public`), the touch icon flattened on
  white.
- **Memrego 2027** (built to the mockup the product owner approved on story 134): ultrasonic-blue
  `#5603ad`, lavender-purple `#8367c7`, rosy-copper (shared with the original), honeydew `#edfdf5`,
  light-green `#69f19a`. Go is an ultrasonic-blue fill (and text on light); the accent (open-item stripe,
  changed row, drop outline, flash tint) is lavender-purple, never text (4.2–4.4 on light); the light page is
  honeydew with violet-black ink `#17122b`; the dark page is deep violet `#120a1f` with honeydew ink.
  Neutrals lean violet. **Variants only where contrast fails (AA), one per need:** lavender-tint `#b9a7e6`
  (go as text on the dark), rosy-copper-deep `#c0433d` (the danger fill under white text, danger text on
  light; the dark's danger text is rosy-copper), light-green-deep `#1a7f45` (success text on light; the dark
  uses light-green). Add no others. The 2027 blocks never paint with the original brand, so an
  installation's brand colours leave the theme alone, rosy-copper aside. The logo is the same mark.

## Testing conventions

- **`composer gates` (`bin/gates.sh`)** stops at the first check that fails: `composer audit`,
  `npm audit --audit-level=high`, Pint, Larastan, PHPUnit, Vitest and the hub CLI tests. A known
  vulnerable dependency fails the gates; that is how one is noticed (no Dependabot, no CI). Moderate npm
  advisories in dev tooling do not fail it.
- **Look at UI changes before calling them done: `npm run shots`.** Vitest in jsdom applies no CSS, so
  layout is checked in a real browser. `UiCheckSeeder` (run on purpose:
  `php artisan db:seed --class=UiCheckSeeder`, not in the default seed; needs `UI_CHECK_PASSWORD`) makes a
  UI-check admin, a demo developer and the `ui-check-demo` project with stress content (long titles and
  names, 28 requests, 18 stories, a sprint in every status, work packages, comments); a rerun resets only
  that project. `scripts/shots/run.mjs` starts headless Chromium (`SHOTS_CHROMIUM`; a snap Chromium needs its
  full path, `/snap/bin/chromium`, to get its profile under `~/snap/chromium/common/`, or it does not start), drives it over the DevTools protocol with Node's built-in
  WebSocket, signs in through the SPA's form, and saves a full-page PNG of every main screen (lists,
  open items, the sprint page, settings tabs, the new-request modal, the menus, 2FA setup) at 390px and
  1280px into `SHOTS_DIR` (default `storage/shots`, gitignored). `SHOTS_LOOKS` (default `original-light`;
  any of `original-light,original-dark,2027-light,2027-dark`) sets the UI-check account's theme and mode
  through the API per look, shoots every signed-in screen in each (a look other than original-light
  prefixes its file names), and leaves the account on original-light. Each screen also runs
  `scripts/shots/overflow.js`: the page scrolling sideways, or a button, pill, field, title or image
  sticking out of its card, modal, row, menu or the viewport (not inside a sideways scroller on purpose).
  Findings go to `findings.json` and the console; any finding exits 1.

- Feature tests requesting the SPA entry call `$this->withoutVite()`. Vue logic is not exercised in PHPUnit —
  Vitest (`npm run test:vue`, jsdom, standalone `vitest.config.js`) covers it, asserting **logic only**,
  never CSS or static markup (jsdom applies no CSS; layout is human-reviewed in the browser).
- Vitest specs locate elements by a fixed name (`data-action`, `data-tab`, `name`, through
  `resources/dashboard/test-find.js`), `role`, `emitted()` or `findComponent`: never by label or text, so a
  wording change breaks no test. When text may be checked is in `.claude/rules/testing.md`.
- A global setup (`resources/dashboard/test-setup.js`, wired via `vitest.config.js` `setupFiles`)
  `setActivePinia(createPinia())` before each test, so store state never leaks between tests and
  store-using components resolve their store without each mount installing the plugin.
- **Unit suite** (`tests/Unit/`, mirrors `app/`): the status enums and their transition maps
  (illegal cases outnumber legal), policies (no-role/wrong-role/cross-project/admin-bypass/approval gate),
  pure model casts/relations.
- **Hard rule:** a test class either owns its DB via `RefreshDatabase`, or must not write to the DB at all
  — `factory()->make()` still persists `belongsTo` defaults, which leak across classes without
  `RefreshDatabase`. Build pure models with `new Model([...])`.
- Guard tests (`BrandComponentsTest`, `BrandFoundationTest`) concatenate all `resources/css/*.css` partials
  and assert the primitive class set + change-once property.
- Data providers use the `#[DataProvider('name')]` attribute (the `@dataProvider` docblock isn't honoured).
- **Membership changes between requests in one test:** the auth guard reuses one `User` object across a
  test's requests, and `roleOn()` answers from that object's loaded memberships. After changing a user's
  membership mid-test, act with `$user->fresh()` or call `$this->app['auth']->forgetGuards()` (as
  `OwnerAuthorizationTest::asAgent()` does). Production builds a fresh user per request, so this is
  test-only.
- **The authorisation matrix** (`tests/Feature/Access/AuthorisationMatrixTest.php`, story 112) checks access
  as a whole: every `api/*` route, for admin, product owner, developer, stakeholder and non-member, on the
  session surface and on the token surface (an agent token of that person, scoped to the project), against
  `authorisation-matrix.php` (`ok` for any 2xx, else the status). One fixture, each request in its own
  rolled-back transaction; writes carry a valid body (`body()`), so a 422 left means state or a file upload
  the sweep does not send. Throttling is off there. After a deliberate access change, run it with
  `MATRIX_RECORD=1` and review the diff of the matrix file: that diff is the review. A guard in the same
  class fails on a route without an entry, and on an entry whose route is gone. `CrossProjectAccessTest`
  sweeps the seams over every project route: a member or token of project A never reaches B (404, or a
  token's 403), B's items never bind under A even for someone on both (404), traversal and encoded-separator
  slugs never reach an endpoint, and every answer carries `nosniff`, `X-Frame-Options: DENY` and
  `X-Hub-Plugin-Version`. Both share the `AccessFixture` trait (one of every item, and route URLs).
- **Don't run the full suite** with a bare `php artisan test` — filter by file/name (see CLAUDE.md).

## Open follow-ups

- A read-only agent project-read endpoint (`GET /api/agent/v1/projects/{slug}`) — none exists yet.
- Flexible client-defined project categorisation (the rigid `kind` enum was removed, not replaced).
- `StoryPicker` still loads the full story list.
- `Projects.vue` / the `/projects` route is a dead stub nothing links to.
- Pint flags `app/Models/UserStoryStatus.php`.