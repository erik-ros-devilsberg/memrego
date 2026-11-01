# Memrego

A standalone, open-source hub for teams doing agile, agentic software development. It is the source
of truth for a team's requests, user stories, sprints and tasks: humans shape and approve the work in
the dashboard, and AI agents pull their work through the agent API, execute it in their own repos and
report back. Everything is behind auth.

**Stack:** Laravel + MariaDB, a client-side Vue SPA dashboard, hand-written BEM CSS (no Tailwind).

**How the system works now** — auth, roles, data model, API, dashboard, the hub plugin — is in
`docs/system.md`. Read the relevant section before changing an area.

## How we work: through the hub (experimental)

This project is developed through the hub itself, to learn how that feels before other projects rely
on it. When something in the flow is awkward or broken, it becomes a request.

**We follow Scrum (the Scrum Guide) as closely as we can, with pragmatism**: the software is only as
good as our dogfooding of it, but this is a team of one. Deviate when there is an opportunity; trust
the developer. When the human takes a shortcut, name what Scrum prescribes in one line, then do it;
never make it a gate. Where the shortcut exposes something the software should support, it becomes a
request.

1. **Requests and stories live in the hub**, not in files. Use the `hub:*` skills (`hub:requests`,
   `hub:backlog`, `hub:work`, `hub:setup`). "Requests" means hub submissions. **New work is always a
   request**, never a story. A story is made only from existing requests, when shaping (one story may
   bundle several), and every request it answers is attached to it.
2. **Shape** stories the product owner marked ready into a hub sprint (`proposed`) with work packages,
   then **stop**: the human
   approves it in the dashboard, which starts it (`in_progress`). Never build a sprint the human has
   not approved. A sprint has no criteria of its own: stories carry their acceptance criteria, and
   the project's Definition of Done applies to every story.
3. **Execute** work package by work package, tests first (red, then green), keeping the work packages
   up to date and `docs/system.md` current. Update the hub **as you go**, one work package at a time:
   claim it and set it `in_progress` when you start it, `done` when its tests pass, then the next. Never
   catch up in a batch afterwards: the hub is how others follow the work, and a claim followed at once
   by `done` leaves their pages stale. When all work packages are done, report it and **stop**:
   never change the sprint's status yourself. The human developer verifies the work (and may add work
   that serves the sprint goal), then sets the sprint to `review`. The human accepts each finished
   story against the Definition of Done and closes the sprint in the dashboard (stories not accepted
   go back to the backlog). `/agile:review` is optional.
4. **Commit** with `/agile:commit` when the human asks.

**`docs/system.md` stays tight:** it describes what the system *is now*, not a changelog. Edit the
relevant topic section in place; when a decision is reversed, rewrite the section and delete the old
prose. Record only how things work plus non-obvious decisions and gotchas.

## Estimating: sprint benchmarks

Measured wall-clock time from sprint approval to sprint end (agent build plus the human's first
check). Use them to size sprints when shaping; record start and end of every sprint and add a row.

| Date | Sprint | Scope | Build | Total |
|---|---|---|---|---|
| 2026-10-25 | `work-packages-modal` | 1 story, 5 requests, 11 work packages: 3 migrations, API rules on both surfaces, comments, module tags, hub CLI + skill, Vue dialog, paging, settings tab, docs; ~45 files changed, 15 new | 33 min | 40 min |
| 2026-10-25 | `stale-pages` | 4 stories (56, 59, 60, 62), 12 work packages: writes return and tell what they changed, project and member notifications, projects and members stores rewritten, mass-write guard test, docs; 45 files changed, 4 new | 15 min | |
| 2026-10-27 | `green-suite-safe-claims` | 2 stories (79, unapproved-sprints-shall-not-be-claimed), 4 work packages: test fix, running-sprint guard on both surfaces with `can.start`, row spec, docs; 13 files changed, 1 new | 6 min | |
| 2026-10-27 | `visible-numbers` | 2 stories (78, 83), 4 work packages: sprint slug on cards, story numbers in the backlog, request numbers on four surfaces, request numbers in event lines, docs | 6 min | |
| 2026-10-27 | `archived-projects` | 1 story (71), 3 work packages: reactivation pinned on the existing project update (no new endpoint), active/archived getters, Archived card, archived page, docs | 3 min | |
| 2026-10-28 | `agent-reads` | 1 story (84), 5 work packages: sprint read with work package references, story read with sprint and request references, agent work package show route, hub CLI 0.4.0 and skills, docs; 15 files changed | 7 min | 12 min |
| 2026-10-28 | `move-requests` | 1 story (82), 4 work packages: move endpoint and policy, double notification, move dialog and store action, docs; 11 files changed, 3 new | 12 min | |
| 2026-10-28 | `ui-follows-the-data` | 1 story (61), 4 work packages: settings, projects, live, shared and auth components on one reactive state; tokens, auth and live events stores as options stores; dashboard numbers as getters, summary endpoint and store removed; source-level guard spec; docs | 15 min | |
| 2026-10-28 | `dashboard-overview` | 1 story (70), 4 work packages: active counts and running work on every project read (constant queries, query-count test), overview cards with counts and a bar, claimed work pulsing on all three bars, overview in the page column, docs; 16 files changed | 13 min | |
| 2026-10-29 | `criteria-lists` | 1 story (77), 6 work packages: criteria as a JSON list with a converting migration, list and text on both surfaces, hub CLI 0.5.0 with `--criterion` and `definition-of-done`, the team edits the Definition of Done (policy, agent route, settings), shared `ListEditor` in four places, criteria ticked at accept, docs; 44 files changed, 8 new | 14 min | |
| 2026-10-29 | `delete-a-user` | 1 story (80), 7 work packages: submitter migration (requests outlive their submitter), delete endpoint with explicit cleanup, last-admin guard, admin users index and page, delete my account in the account menu, "Deleted user" on five surfaces, docs; 29 files changed, 7 new | 11 min | |
| 2026-10-29 | `request-votes` | 1 story (88), 7 work packages: request votes (table, endpoints, row tally on every response), request comments (table, endpoints, count), agent read of request comments with hub CLI 0.6.0, story votes removed, shared VoteControl on the request detail, comments generalised into one thread for stories and requests, docs; ~60 files changed | 17 min | |
| 2026-10-30 | `sign-off-in-one-dialog` | 1 story (85), 4 work packages: shared `AcceptanceChecklist` (v-model complete) under the accept dialog, Accept in place in the sign-off dialog, Back to the backlog on every listed story, docs; 8 files changed, 2 new | 7 min | |
| 2026-10-30 | `skin-the-installation` | 1 story (92), 4 work packages: one-row installation settings (palette, raster logo as WebP, admin API, public versioned logo route), brand written into the SPA shell (`html:root` style block and JSON), installation store and admin page, logo in header and sign-in card, docs; 26 files changed, 14 new | 11 min | |
| 2026-10-30 | `roadmaps` | 1 story (81), 7 work packages: roadmaps and milestones (2 migrations, models, policy; stakeholders read), session API with choose and reorder, two comment threads, roadmap and milestone notification types, roadmaps store with live take and event-log marks, fold-out Roadmaps page with milestone dialog, comments store for four thread types, docs; ~62 files changed, 39 new | ~25 min | |
| 2026-10-30 | `one-user-per-email` | 1 story (91), 3 work packages: tests pinning the case-insensitive collation, lowercase on three write paths plus a data migration (not run), docs; 7 files changed, 2 new | 3 min | |
| 2026-10-30 | `story-page-orientation` | 2 stories (78, 90), 4 work packages: linked request unfolds on the story page (requests store's `openId`, cleared on mount and unmount), sprint button group, story 78 checked (no code), docs; 4 files changed | 6 min | |
| 2026-11-01 | `live-feed-on-a-phone` | 1 story (72), 4 work packages: connection state from live.js to the live events store (no config, unavailable, dropped), drop and wake resync (connecting counts as a drop, hidden then shown resyncs once), feed lines wrap with the state in the line and the bell's list, docs; 10 files changed | 6 min | |
| 2026-11-01 | `agents-read-story-comments` | 1 story (87), 3 work packages: agent story comments route (read only) and `comment_count` on the story read, hub CLI 0.7.0 `stories comments` with backlog and work skills, docs; 10 files changed, 1 new | 4 min | |
| 2026-11-01 | `archived-read-only` | 1 story (86), 5 work packages: one archived guard trait in 11 policies (admins included) plus a `project.writable` middleware on both surfaces, reactivation as the one write (`reactivate` ability), token abilities moved into the policy, `comment` and `vote` flags, route-table sweep tests for writes and can blocks, archived banner with Reactivate and store reload on status change, comment box, vote and link gated, docs; 34 files changed, 5 new | 14 min | |
| 2026-11-06 | `small-frictions` | 3 stories (97, 98, 99), 5 work packages: action group wraps at 390px, functional colour names, cerulean dropped with saved palettes tolerated, vote control inside the request rows, docs; 25 files changed, 2 new | 21 min | |
| 2026-11-06 | `repositories-and-ready-stories` | 2 stories (94, 96), 10 work packages: repositories table with `repo_url` dropped, session API, a work package names its repository on both surfaces, agent read with hub CLI 0.7.0, settings tab, dialog and row, `ready` status, agents plan only from ready stories, Mark ready on the story page, docs; 68 files changed, 16 new | not measured (paused) | |
| 2026-11-07 | `dont-be-a-d-bag-license` | 1 story (93), 4 work packages: license codes (HMAC over the date) and `license:make`, license on the installation with a mocked payment, `.notice-bar` reminder with a license dialog, license section on the installation page, docs; 20 files changed, 8 new | ~3 h 10 min wall-clock, incl. two question rounds (price, who pays, new CSS primitive) and a stalled shots run | |
| 2026-11-09 | `agents-comment-on-stories` | 1 story (100), 4 work packages: agent read and add on story comments through a shared `ManagesStoryComments`, `comment_count` on the agent story read, hub CLI 0.8.0 `stories comments`/`comment`, skills, docs; 13 files changed, 3 new | 7 min | |
| 2026-11-09 | `agent-chat` | 1 story (95), 8 work packages: chat messages per project per token (migration, not run), agent and session APIs with read marking, `ChatChanged` outside the event feed, chats store, header chat icon with pill, chat page with agent list, hub CLI 0.9.0 `chat read`/`post`, work skill loop, UI-check seed, docs; 32 files changed, 11 new | 21 min | |

- Rough rate: ~1–3 min build per work package; one design round with the human (mockup approval,
  open questions) is included where there was one.
- Shaping can cost more than building: before `stale-pages`, a sprint planned without reading the
  stories was cancelled after an hour of rework.
- Not included: running migrations, `npm run shots`, review and acceptance.

## Hard rules

- **Never touch the dev database** with migrations or artisan DB commands — the human runs those.
  Normal hub API use (the `hub` CLI) is fine.
- **Never print or read out tokens** (`.env`, agent tokens).
- **Never use emojis** in code, comments or commit messages.
- **Never push.** Commit only when asked.

## Commands

- `composer gates` — every check (Pint, Larastan, PHPUnit, Vitest, hub CLI, `composer audit`); run it before
  reporting work done
- `composer dev` — server (<http://localhost:8050>, the SPA at `/`), queue, logs and Vite together
- `php artisan test tests/Feature/SprintTest.php --filter=test_name` — PHPUnit, against `central_planning_test`
- `npm run test:vue` — Vitest component tests
- `python3 -m unittest discover plugins/hub/tests` — the hub CLI's tests
- `vendor/bin/pint` — PHP formatter (source of truth for whitespace)
- `vendor/bin/phpstan analyse` — Larastan, level 8, must stay at zero errors
- `php artisan make:admin <email>` — create a login (public registration is disabled)
- `php artisan agent:token <email> --project=<slug>` (repeatable, or `--all`) — mint an agent token

First-time setup: `composer install && npm install`, copy `.env.example` to `.env`, set `DB_*`,
`php artisan key:generate`, then the human runs `php artisan migrate`.

Area-specific conventions load on their own from `.claude/rules/` (PHP, tests, frontend).
