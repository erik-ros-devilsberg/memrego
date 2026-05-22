---
story: Vue dashboard shell
created: 2026-05-22
---

## Description

The dashboard is a standalone Vue SPA, served by Laravel under `/dashboard`. Crucially: no server-side rendering, no Tailwind. Styling builds on the existing BEM CSS in `../devilsberg.com/src/css/` — we copy or extract the parts we need into a central CSS module in this repo so the hub has a consistent visual identity with the marketing site without depending on it at runtime.

This story produces the shell: build pipeline, mounting, a working router with two empty placeholder routes, and the imported central CSS. No real data yet.

## Acceptance Criteria

- A Vue 3 application is built with Vite and committed under (for example) `resources/dashboard/`.
- `npm run build` produces production assets that Laravel serves; `npm run dev` works for local development with HMR.
- The dashboard is mounted on a Blade view at `GET /dashboard` (and `/dashboard/{any}` for client-side routing). The route requires authentication.
- Vue Router is configured with at least two placeholder routes (e.g. `/dashboard` overview and `/dashboard/projects`) that render distinct headings.
- A central CSS file (`resources/css/app.css` or similar) imports / adapts the existing BEM modules from `../devilsberg.com/src/css/` (base, components, layout). Tailwind is NOT installed.
- The shell renders the authenticated user's name and a logout link.
- No console errors in production build; lint and type checks pass if configured.
- Notes in `docs/system.md` document the chosen Vite/Vue versions and the CSS adoption strategy.
