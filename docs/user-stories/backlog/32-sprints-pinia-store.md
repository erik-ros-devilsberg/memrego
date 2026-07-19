---
story: Sprints Pinia store
created: 2026-07-19
---

## Description

Following the store pattern established in story 29, give **sprints** their own
Pinia store. Today `SprintList.vue` and `SprintDetail.vue` fetch and mutate a
project's sprints independently, so shaping, approval, or a status change in the
detail view does not reflect in the list without a reload. Move this to a
per-project store so the sprint list and the sprint review/approve view share
one source of truth.

## Acceptance Criteria

- A `sprints` Pinia store keyed by project slug, following story 29's
  conventions.
- Actions cover load (cached per slug), create/shape, update, and the
  approval/status transitions the sprint surface exposes; each mutates store
  state so all consumers update reactively.
- `SprintList.vue` and `SprintDetail.vue` read/write through the store, not
  direct API calls.
- The detail view resolves its sprint from the store (fetching by slug if not
  present); approving or otherwise changing it updates the list without a reload.
- Per-sprint `can` flags and any `meta` are preserved from the resource
  (including the human-only approval gate — an agent/token request must not gain
  approval rights through the store).
- Loading/error states are handled; existing behaviour is unchanged and tests
  are green, with new store tests for the actions.
- No backend change.

## Notes

- Depends on story 29.
- Sprints are per project; key the store's state by slug.
