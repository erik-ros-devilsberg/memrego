---
story: Projects overview dashboard
created: 2026-05-22
---

## Description

The first real dashboard view. After login, Erik (or any user) lands on `/dashboard` and sees every project they have access to at a glance — name, kind, status, a small summary metric (e.g. open stories count once that resource exists, otherwise just a placeholder counter), and a click-through to the per-project page (story 08).

This view is the "everything at a glance" promise of the hub. It should feel calm and scannable; no Tailwind utility soup — use the central BEM CSS components.

## Acceptance Criteria

- `GET /dashboard` (the default Vue Router route) shows a card or row per visible project.
- Each project entry shows: name, kind badge, status indicator, short description, and a "View" link to the per-project page.
- The list is fetched from `GET /api/projects` (story 06) — no hardcoded list in the Vue app.
- Projects are grouped or sortable by `kind` (brands first, agentic next, oss last is a reasonable default; finalize during shaping).
- A loading state shows while data fetches; an empty state shows if the user has no projects visible.
- The page is responsive (works on a phone-sized viewport).
- Visual styling uses the central BEM CSS (`card`, `card__header`, etc. from the existing devilsberg.com design system).
- Tests: a Vue component test renders the page with mocked API data, and an HTTP test confirms the API endpoint returns the right shape.
