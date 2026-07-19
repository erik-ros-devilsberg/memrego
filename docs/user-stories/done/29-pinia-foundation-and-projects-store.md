---
story: Introduce Pinia and a projects store (single source of truth)
created: 2026-07-19
---

## Description

The dashboard SPA has no state layer. Every component fetches the API into its
own local `ref`, so the same entity is loaded and held in several places at once
with no shared source of truth. The visible symptom: adding a project updates
the sidebar list (`App.vue`) but not the Overview grid (`Overview.vue`) — each
fetched `/api/projects` independently, and only the sidebar's copy is patched on
`created`, so a full page reload is the only way to reconcile them.

This story introduces **Pinia** as the SPA state layer, establishes the store
conventions every entity store will follow, and delivers the **projects store**
as the reference implementation — fixing the sidebar/overview divergence as its
proof.

It is the first of a set: every domain entity gets its own Pinia store
(submissions, user stories, sprints, members, agent tokens follow in sibling
stories 30-34). Pinia also serves the standing goal of extracting the dashboard
into its own repo — a real store boundary makes that split clean.

### Conventions to establish (the pattern the other entity stores copy)

- Pinia is registered once in `app.js` (`createPinia()`); no other global wiring.
- Stores live in `resources/dashboard/stores/`, one file per entity.
- Stores are composition/setup style: `defineStore('projects', () => { ... })`.
- All API access for the entity moves into store actions; components never call
  `apiGet`/`apiPost`/`apiPatch` for that entity directly. `api.js` stays the
  fetch/CSRF transport that store actions call.
- State exposes the collection plus `loading` / `error`; actions cover load
  (cached — no refetch when already loaded), create, update, and remove/archive,
  each mutating store state so every consumer updates reactively.
- Policy `can` flags and any `meta` (e.g. `can_create`) carried on the resource
  are preserved in the store, never re-derived in components.
- Per-project entities (stories 30-34) key their state by project slug; the
  projects store is a single global collection.

### Projects store (reference implementation)

- One `useProjectsStore` holds the project list.
- `App.vue` sidebar and `Overview.vue` grid both read from it — one fetch, one
  source of truth.
- `ProjectModal` create/update and project archive go through store actions, so
  a new or edited project appears in the sidebar and the overview at once.
- `ProjectDetail.vue` reads the single project from the store (fetching by slug
  if not already present); a slug/name/status change reflects in the sidebar and
  overview immediately.

## Acceptance Criteria

- Pinia is a dependency and is registered in `app.js`; `resources/dashboard/stores/`
  exists and follows the documented conventions.
- A `projects` store is the single source of truth for the project list.
- `App.vue` and `Overview.vue` no longer fetch `/api/projects` themselves; both
  render from the store.
- Adding a project shows it in **both** the sidebar and the Overview grid with no
  page reload (the reported bug is fixed).
- Editing a project (name/slug/status/etc.) updates every place it is shown
  without a reload; archiving reflects everywhere.
- `ProjectDetail.vue` uses the store for the single project; deep-linking to a
  project not yet in the store still works (the store fetches it by slug).
- Loading and error states are preserved (Overview keeps its retry control).
- Existing Vue tests are updated to the store and pass; new tests cover the
  store's actions (load caching, create/update/remove mutations) and that a
  create is reflected across consumers.
- No API or policy change — this is a frontend state refactor only.

## Notes

- The dashboard is slated to become its own repo; Pinia is chosen over a bare
  shared `ref` module to match that direction and to standardise the pattern
  across entities.
- Keep `api.js` as the transport; stores call it, they do not replace it.
- No new backend endpoints; `GET /api/projects` already returns the visible set.
