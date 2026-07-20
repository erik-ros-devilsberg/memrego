---
sprint: Sprints Pinia Store
stories:
  - 32-sprints-pinia-store
status: in-progress
created: 2026-07-19
---

## Goal

Sprints are fetched and mutated independently by `SprintList.vue` and
`SprintDetail.vue`, so shaping, approval, or a status change in the detail view
does not reflect in the list without a reload. This sprint gives sprints a
per-project Pinia store following the story-29 pattern, so the sprint list and
the review/approve view share one source of truth.

## Acceptance Criteria

- [x] A `sprints` Pinia store keyed by project slug, following the story-29
      conventions.
- [x] Actions cover `load` (cached per slug), plus `update` and `transition`
      (approve/cancel); each merges into store state so all consumers update
      reactively.
- [x] `SprintList.vue` and `SprintDetail.vue` read/write through the store, not
      direct API calls (`/api/projects/{slug}/sprints[/{sprintSlug}]`).
- [x] `SprintDetail.vue` fetches its sprint through the store; approving/changing
      it folds the new status into the list without a reload. (It always fetches:
      the index summary lacks the `stories` relation the detail needs.)
- [x] The human-only approval gate stays server-side — `transition` just calls
      the API; the store grants no client-side reach. `upsert` merges index/show
      shapes so `stories_count`/`shaped_by_name` survive a detail write.
- [x] Loading/error states are handled; existing behaviour is unchanged (both
      component specs pass as-is).
- [x] No backend change.

## Tasks

- [x] Write tests for the sprints store: `load` caches/de-dupes per slug, buckets
      independent, `fetchOne`/`update`/`transition` merge and keep list-only
      fields, approve reflects the new status.
- [x] Confirm `SprintList`/`SprintDetail` specs still hold via the store (they
      pass unchanged).
- [x] Implement `resources/dashboard/stores/sprints.js` keyed by slug.
- [x] Refactor `SprintList.vue` and `SprintDetail.vue` onto the store.
- [x] Run `npm run test:vue` (all 115 pass) and `npm run build` (compiles).

## Risks and Open Questions

- Depends on story 29 (Pinia foundation and store conventions) — execute that
  sprint first.
- The approval gate is authorisation-sensitive: keep it driven by the resource's
  `can` flags, never re-derived client-side, so the human-only rule holds.
