---
sprint: User Stories Pinia Store
stories:
  - 31-user-stories-pinia-store
status: planned
created: 2026-07-19
---

## Goal

User stories are fetched and mutated independently by `StoryList.vue`,
`StoryForm.vue`, and `StoryEdit.vue`, so a create, edit, or status change in one
surface does not reflect in the others without a reload. This sprint gives user
stories a per-project Pinia store following the story-29 pattern, so the list
and the single-story edit view share one source of truth.

## Acceptance Criteria

- [ ] A `stories` Pinia store keyed by project slug, following the story-29
      conventions.
- [ ] Actions cover `load` (cached per slug), `create`, `update`, and
      status/lifecycle transitions (e.g. reopen); each mutates store state so
      all consumers update reactively.
- [ ] `StoryList.vue`, `StoryForm.vue`, and `StoryEdit.vue` read/write through
      the store, not direct API calls
      (`/api/projects/{slug}/stories[/{storySlug}]`).
- [ ] `StoryEdit.vue` resolves its story from the store (fetching by slug when
      not present); a change there updates the list without a reload.
- [ ] Per-story `can` flags and any `meta` are preserved from the resource.
- [ ] Loading/error states are handled; existing behaviour is unchanged.
- [ ] No backend change.

## Tasks

- [ ] Write tests for the stories store: `load` caches per slug; `create`,
      `update`, and reopen/status transitions mutate the slug's list; edit-view
      resolution by slug works.
- [ ] Update `StoryList`/`StoryForm`/`StoryEdit` specs to assert they read/write
      via the store.
- [ ] Implement `resources/dashboard/stores/stories.js` keyed by slug.
- [ ] Refactor `StoryList.vue`, `StoryForm.vue`, and `StoryEdit.vue` onto the
      store.
- [ ] Run `npm run test:vue` for the affected specs and get them green.

## Risks and Open Questions

- Depends on story 29 (Pinia foundation and store conventions) — execute that
  sprint first.
- `StoryEdit.vue` is a routed view keyed on `storySlug`; keep its
  fetch-by-slug/delete/reopen flows working when sourced from the store.
