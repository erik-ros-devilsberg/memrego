---
story: Dashboard Update — Layout, Nav, and Card Styling
created: 2026-07-05
---

## Description

A batch of dashboard tweaks to improve the shell layout and project overview at
POC stage. Also drops the hardcoded project categorisation (`brand` / `agentic`
/ `oss` / `internal`), which is too rigid — real clients will have their own
categories, and elaborate categorisation is not POC work.

## Acceptance Criteria

### Navigation

- The nav moves from a horizontal header bar to a **column on the left**
  (sidebar layout).
- The nav/menu is styled (not just default links) — consistent with the dark
  brand look.
- The **Projects** link is removed from the menu.

### Branding

- The Devilsberg logo in the shell is **larger** than its current 32px height.

### Project cards

- Cards use a **background colour distinct from the main surface** (so they read
  as raised panels, not flush with the page).
- Cards have **no border**.

### Categorisation — remove the `kind` field entirely

The rigid `brand` / `agentic` / `oss` / `internal` enum is removed across the
whole stack, not just the UI grouping:

- **Overview** shows a **flat list of projects** — grouping logic and the
  `KIND_ORDER` / `KIND_LABELS` maps are gone (`Overview.vue`).
- The `kind` **badge** is removed from both `Overview.vue` and
  `ProjectDetail.vue`, along with the now-dead `badge--*` CSS.
- Backend validation for `kind` is removed from `StoreProjectRequest` and
  `UpdateProjectRequest`.
- `kind` is removed from the `Project` model's fillable list.
- The `kind` column is dropped from the projects table migration, and removed
  from `ProjectFactory` and `ProjectSeeder`.
- Tests referencing `kind` are updated (`Overview.spec.js`,
  `ProjectDetail.spec.js`) — including the "grouped by kind" test.
- After the change the app runs clean with no `kind` references remaining
  (grep-clean, tests green).
- Flexible / client-defined categorisation is a separate, post-POC story.

## Notes

- POC-stage: keep it simple. No replacement categorisation model here — the
  field is simply removed.
- Migration approach: since this is POC, dropping the column via
  `migrate:fresh` is acceptable; a dedicated drop-column migration is optional.
