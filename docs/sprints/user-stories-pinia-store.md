---
sprint: User Stories Pinia Store
stories:
  - 31-user-stories-pinia-store
status: in-progress
created: 2026-07-19
---

## Goal

User stories are fetched and mutated independently by `StoryList.vue`,
`StoryForm.vue`, and `StoryEdit.vue`, so a create, edit, or status change in one
surface does not reflect in the others without a reload. This sprint gives user
stories a per-project Pinia store following the story-29 pattern, so the list
and the single-story edit view share one source of truth.

## Acceptance Criteria

- [x] A `stories` Pinia store keyed by project slug, following the story-29
      conventions.
- [x] Actions cover `load` (cached per slug), `create`, `update` (one PATCH
      action for status-only and full edits incl. `reopen`), and `remove`
      (soft-archive); each mutates store state so all consumers update reactively.
- [x] `StoryList.vue`, `StoryForm.vue`, and `StoryEdit.vue` read/write through
      the store, not direct API calls
      (`/api/projects/{slug}/stories[/{storySlug}]`).
- [x] `StoryEdit.vue` resolves its story from the store (index carries full
      fields; fetch by slug only for a cold deep-link); save/delete update the
      list without a reload.
- [x] Per-story `can` flags and the list's `can_create` meta are preserved.
- [x] Loading/error states are handled; existing behaviour is unchanged.
- [x] No backend change.

## Tasks

- [x] Write tests for the stories store: `load` caches/de-dupes per slug, buckets
      independent, `create` appends, `update` replaces, `findStory`/`fetchOne`,
      `remove` reflects the archived status.
- [x] Update `StoryList`/`StoryForm`/`StoryEdit` specs to the store (list's
      create test now drives the real store path end-to-end).
- [x] Implement `resources/dashboard/stores/stories.js` keyed by slug.
- [x] Refactor `StoryList.vue`, `StoryForm.vue`, and `StoryEdit.vue` onto the
      store.
- [x] Run `npm run test:vue` (all 98 pass) and `npm run build` (compiles).

## Risks and Open Questions

- Depends on story 29 (Pinia foundation and store conventions) — execute that
  sprint first.
- `StoryEdit.vue` is a routed view keyed on `storySlug`; keep its
  fetch-by-slug/delete/reopen flows working when sourced from the store.
