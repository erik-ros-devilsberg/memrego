---
sprint: Sprints Pinia Store
stories:
  - 32-sprints-pinia-store
status: planned
created: 2026-07-19
---

## Goal

Sprints are fetched and mutated independently by `SprintList.vue` and
`SprintDetail.vue`, so shaping, approval, or a status change in the detail view
does not reflect in the list without a reload. This sprint gives sprints a
per-project Pinia store following the story-29 pattern, so the sprint list and
the review/approve view share one source of truth.

## Acceptance Criteria

- [ ] A `sprints` Pinia store keyed by project slug, following the story-29
      conventions.
- [ ] Actions cover `load` (cached per slug), plus the update/approval/status
      transitions the sprint surface exposes; each mutates store state so all
      consumers update reactively.
- [ ] `SprintList.vue` and `SprintDetail.vue` read/write through the store, not
      direct API calls (`/api/projects/{slug}/sprints[/{sprintSlug}]`).
- [ ] `SprintDetail.vue` resolves its sprint from the store (fetching by slug
      when not present); approving/changing it updates the list without a reload.
- [ ] Per-sprint `can` flags and any `meta` are preserved from the resource,
      including the human-only approval gate — a token/agent request must not
      gain approval rights through the store.
- [ ] Loading/error states are handled; existing behaviour is unchanged.
- [ ] No backend change.

## Tasks

- [ ] Write tests for the sprints store: `load` caches per slug; update and
      approval/status transitions mutate the slug's list; detail resolution by
      slug works.
- [ ] Update `SprintList`/`SprintDetail` specs to assert they read/write via the
      store.
- [ ] Implement `resources/dashboard/stores/sprints.js` keyed by slug.
- [ ] Refactor `SprintList.vue` and `SprintDetail.vue` onto the store.
- [ ] Run `npm run test:vue` for the affected specs and get them green.

## Risks and Open Questions

- Depends on story 29 (Pinia foundation and store conventions) — execute that
  sprint first.
- The approval gate is authorisation-sensitive: keep it driven by the resource's
  `can` flags, never re-derived client-side, so the human-only rule holds.
