---
story: Submissions Pinia store
created: 2026-07-19
---

## Description

Following the store pattern established in story 29, give **submissions**
(feature requests / bug reports) their own Pinia store. Today
`SubmissionList.vue` fetches `/api/projects/{slug}/submissions` into a local ref
and `SubmissionForm.vue` POSTs/PATCHes directly, so a created or edited
submission only updates the one list that happens to hold the callback. Move
this to a per-project store so every consumer of a project's submissions stays
in sync.

## Acceptance Criteria

- A `submissions` Pinia store keyed by project slug, following story 29's
  conventions.
- Actions cover load (cached per slug), create, and update; each mutates store
  state so the list reflects changes without a reload or manual patching.
- `SubmissionList.vue` and `SubmissionForm.vue` read/write through the store,
  not direct `apiGet`/`apiPost`/`apiPatch`.
- Per-row `can` flags and any list `meta` are preserved from the resource.
- Creating a submission (including one with no body — the description is
  optional) appears in the list immediately; editing updates it in place.
- Loading/error states are handled; existing behaviour is unchanged and tests
  are green, with new store tests for the actions.
- No backend change.

## Notes

- Depends on story 29 (the store foundation and conventions).
- Submissions are per project; scope the store's state by slug so switching
  projects does not cross-contaminate lists.
