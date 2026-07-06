---
sprint: Dashboard Layout and Kind Removal
stories:
  - 21-dashboard-update
status: done
created: 2026-07-05
---

## Goal

A batch of POC-stage dashboard improvements: a left sidebar nav, a bigger logo, and raised (borderless) project cards. It also removes the rigid `brand`/`agentic`/`oss`/`internal` `kind` enum across the whole stack — that categorisation is too rigid for real clients and isn't POC work. Flexible, client-defined categorisation is a separate later story; here the field is simply removed.

## Acceptance Criteria

### Navigation & shell

- [ ] The shell nav renders as a **left column (sidebar)**, not a horizontal header bar, and is styled to the dark brand look (not bare default links).
- [ ] The **Projects** link is removed from the nav (the Overview link remains). The `/projects` route may stay registered; only the menu entry goes.
- [ ] The Devilsberg logo in the shell renders **larger than its current 32px height**.

### Project cards

- [ ] Dashboard cards use the **single shared `.card` class** (no bespoke `.project-card`); `.card` gets a background **visibly distinct from the page surface** (reads as a raised panel) and **no border**. Overview's cards switch from `.project-card` to `.card`, and the old `.project-card` rules are deleted.

### Remove `kind` across the stack

- [ ] **Overview** renders a **flat list of projects** (alphabetical) — no kind grouping; `KIND_ORDER`/`KIND_LABELS` and the `groups` computed are gone from `Overview.vue`.
- [ ] The `kind` **badge** is gone from `Overview.vue` and `ProjectDetail.vue`, and the now-dead `badge--brand/agentic/oss/internal` CSS is removed from `resources/css/app.css`.
- [ ] `kind` validation is removed from `StoreProjectRequest` and `UpdateProjectRequest`; creating/updating a project **without** a `kind` field succeeds (was previously `required`).
- [ ] `kind` is removed from `Project`'s fillable list, from the `create_projects_table` migration, from `ProjectFactory`, and from `ProjectSeeder`.
- [ ] Tests referencing `kind` are updated: `Overview.spec.js` (the "grouped by kind" test becomes a flat-list test), `ProjectDetail.spec.js` (drop the `badge--brand` assertion), and `ProjectControllerTest` (drop `kind` from payloads/assertions).
- [ ] After the change, no project-categorisation `kind` references remain in `app/`, `resources/`, `database/`, `tests/` and both suites are green. (The unrelated word "kind" in a `SubmissionType.php` comment is **not** a match — leave it.)

## Tasks

- [ ] Write/adjust tests first: `Overview.spec.js` flat-list render (no group titles, no badge), `ProjectDetail.spec.js` badge removed, `ProjectControllerTest` create/update without `kind`, and a brand-CSS guard that `.project-card` has a distinct background and no border. Update the shell logo spec to assert the larger height.
- [ ] Rework `App.vue` + shell CSS: sidebar layout, styled nav, Projects link removed, larger logo.
- [ ] Restyle the shared `.card` in `resources/css/app.css`: raised background token, no border. Point Overview's cards at `.card`, delete the `.project-card` rules, and delete the dead `badge--*` rules.
- [ ] Strip `kind` from `Overview.vue` (flat list) and `ProjectDetail.vue` (badge).
- [ ] Strip `kind` from `StoreProjectRequest`, `UpdateProjectRequest`, `Project` fillable, the `create_projects_table` migration, `ProjectFactory`, and `ProjectSeeder`.
- [ ] Grep-verify no project-categorisation `kind` remains; run `php artisan test` (SQLite, no dev-DB touch) and `npm run test:vue` green.

## Risks and Open Questions

- **DB sync is Erik's to run.** Execution will edit the `create_projects_table` migration to drop the column but will **not** run any migration (migrations are hard-denied). Tests run on in-memory SQLite so they pass regardless. To sync the dev MariaDB, **Erik runs `php artisan migrate:fresh` (and re-seeds)** himself — the plan will call this out at the end rather than doing it. A dedicated drop-column migration is an alternative if a fresh wipe isn't wanted; default is the POC edit-in-place approach the story allows.
- **Card background token (open).** No elevated-surface token exists today (the brand-dark work deliberately used Onyx-on-Onyx + borders). This sprint introduces a raised surface; default is a subtle Blue-Slate-tinted lift over Onyx, subject to your visual review. Flag if you want a specific value.
- **Logo size (open).** "Larger than 32px" — default ~48px, adjustable on review.
- **`/projects` route left registered.** Only the nav link is removed; the route/`Projects.vue` stay unless you want them deleted too.
