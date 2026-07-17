---
story: Project page reorganisation
created: 2026-07-17
---

## Description

The project detail page currently flows all four sections — goals & priorities, user stories, sprints, requests — into balanced CSS multicol columns, so where a section lands is incidental. Give the page a deliberate structure instead: requests on the left, the work (user stories and sprints) on the right, and goals & priorities lifted out of the section flow into the page header where they read as project framing rather than as another list.

The same multicol container is why the story and submission modals open trapped inside their own section instead of over the page. `.modal-overlay` is already `position: fixed; inset: 0`, but a multicol fragmentation context constrains its fixed-position descendants, so the overlay is scoped to its column. The overlay needs to escape the section subtree entirely — teleport it to `body` — rather than be patched with more CSS.

The header also loses its status *word*. The dot carries status on its own, and it should sit as an attribute of the project rather than occupying its own line of content.

This story supersedes the placement criterion in story 14 (project goals and priorities), which specified goals and priorities as a column section. Story 14's data model, API, and permission criteria are unaffected — only where the dashboard renders them changes.

## Acceptance Criteria

### Layout

- The project detail page uses an explicit two-column layout, replacing the `columns: 2` multicol section flow in `resources/css/project-detail.css`.
- The left column holds requests (submissions) only.
- The right column holds user stories and sprints, in that order.
- The columns stack into a single column on narrow viewports, requests first.
- `project.config.dashboard_sections` is dropped. The fixed left/right layout is the layout; per-project section ordering and visibility no longer exist. This removes the `DEFAULT_SECTIONS` / `SECTION_META` / `sections` machinery from `ProjectDetail.vue` and the config-driven ordering tests from `ProjectDetail.spec.js`.
- The `project.config` JSON column itself stays — only the `dashboard_sections` key is retired. No migration is needed; the key is simply no longer read.
- `docs/system.md` records the removal and its rationale, superseding the "Config-driven sections" note from the story 08 sprint.

### Header

- Goals and priorities render in the page header, alongside the project name, repo link, and description — not as a column section.
- The header remains readable when a project has no goals and no priorities.

### Status

- The status label text is removed from the header for every status — no `active`, `paused`, or `archived` word. The status dot is the only visible status indicator.
- The dot moves out of a standalone meta row and reads as an attribute of the project. Exact placement is a design decision for shaping; the title row is the obvious candidate.
- With the word gone, the dot carries the whole meaning, so it is no longer `aria-hidden`: it exposes the status as text to assistive tech and on hover.
- The `active | paused | archived` enum and its API representation are unchanged — this is presentation only.

### Modals

- Every modal (story form, submission form, and any future dialog) covers the full viewport, regardless of which section or column opened it.
- The overlay renders outside the section subtree — teleported to `body` — so no ancestor layout context can constrain it.
- The single shared `.modal-overlay` / `.modal` shell keeps working for all dialogs; no per-dialog overlay variants.

### Other

- The "← Back to projects" link is removed. The dashboard shell nav already carries an "Overview" link to the projects list plus per-project links, so the in-page back link is redundant.
- Layout follows the CSS rules in CLAUDE.md: reuse the shared `.card` class for panels, extend existing rules rather than minting bespoke per-column classes. Styles orphaned by the removed back link, status label, and multicol flow are deleted rather than left behind.

### Tests

- `ProjectDetail.spec.js` covers: requests render in the left column; stories and sprints render in the right column in order; goals and priorities render in the header; no status word renders for any of the three statuses; no back link renders.
- A modal test asserts the overlay mounts outside the section subtree.
