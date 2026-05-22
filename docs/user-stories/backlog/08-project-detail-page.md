---
story: Project detail page
created: 2026-05-22
---

## Description

Clicking a project on the overview opens its detail page. This is the per-project workspace: project metadata at the top, then sections for goals & priorities (story 14), user stories (story 09), and active/recent sprints (story 11). Sections that don't have data yet show a friendly empty state — the layout is built once and fills in as later stories land.

Customization per project (mentioned in the requirements) lives in `project.config` (json). For now: support a `dashboard_sections` array in config that orders or hides sections. Default to all sections visible if config is empty.

## Acceptance Criteria

- `GET /dashboard/projects/:slug` renders the project detail page.
- The page fetches `GET /api/projects/:slug` and shows: name, description, kind, status, repo URL (if any).
- The page lays out section slots for: Goals & priorities, User stories, Sprints. Each slot shows an empty-state message if the underlying resource doesn't exist yet.
- `project.config.dashboard_sections` (if present) controls the order and visibility of slots. Absent or empty config = default order, everything visible.
- Users who can't access the project get a 403 from the API and a friendly "no access" page in the SPA.
- A "Back to projects" link returns to the overview.
- Styling uses the central BEM CSS — section blocks follow the `card`/`card__block` pattern.
- Tests: component test for the page with mocked data, including a case where config hides one section.
