---
story: User stories Pinia store
created: 2026-07-19
---

## Description

Following the store pattern established in story 29, give **user stories** their
own Pinia store. Today `StoryList.vue`, `StoryForm.vue`, and `StoryEdit.vue`
each fetch and mutate the project's stories independently, so a create, edit, or
status change in one surface does not reflect in the others without a reload.
Move this to a per-project store so the list and the single-story edit view
share one source of truth.

## Acceptance Criteria

- A `stories` Pinia store keyed by project slug, following story 29's
  conventions.
- Actions cover load (cached per slug), create, update, and status/lifecycle
  transitions (e.g. reopen); each mutates store state so all consumers update
  reactively.
- `StoryList.vue`, `StoryForm.vue`, and `StoryEdit.vue` read/write through the
  store, not direct API calls.
- The single-story edit view resolves its story from the store (fetching by slug
  if not present), and a change there updates the list without a reload.
- Per-story `can` flags and any `meta` are preserved from the resource.
- Loading/error states are handled; existing behaviour is unchanged and tests
  are green, with new store tests for the actions.
- No backend change.

## Notes

- Depends on story 29.
- User stories are per project; key the store's state by slug.
