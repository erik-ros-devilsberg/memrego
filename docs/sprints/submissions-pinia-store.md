---
sprint: Submissions Pinia Store
stories:
  - 30-submissions-pinia-store
status: in-progress
created: 2026-07-19
---

## Goal

Submissions (feature requests / bug reports) are fetched and mutated
independently by `SubmissionList.vue` and `SubmissionForm.vue`, so a created or
edited request only updates the surface that holds the callback. This sprint
gives submissions a per-project Pinia store following the story-29 pattern, so a
project's requests are one source of truth.

## Acceptance Criteria

- [x] A `submissions` Pinia store keyed by project slug, following the story-29
      conventions.
- [x] Actions cover `load` (cached per slug), `create`, and `update`; each
      mutates store state so the list reflects changes without a reload.
- [x] `SubmissionList.vue` and `SubmissionForm.vue` read/write through the store,
      not direct `apiGet`/`apiPost`/`apiPatch`
      (`/api/projects/{slug}/submissions[/{id}]`).
- [x] Per-row `can` flags and the list's `can_create` meta are preserved from the
      resource.
- [x] Creating a submission (including one with no body — description is
      optional) appears in the list immediately; editing updates it in place.
- [x] Loading/error states are handled; existing behaviour is unchanged.
- [x] No backend change.

## Tasks

- [x] Write tests for the submissions store: `load` caches per slug and de-dupes,
      `create`/`update` mutate the slug's list, buckets stay independent per slug.
- [x] Update `SubmissionList`/`SubmissionForm` specs to the store (the list's
      create/edit tests now exercise the real store path end-to-end).
- [x] Implement `resources/dashboard/stores/submissions.js` keyed by slug.
- [x] Refactor `SubmissionList.vue` and `SubmissionForm.vue` onto the store.
- [x] Run `npm run test:vue` (all 91 pass) and `npm run build` (compiles).

## Risks and Open Questions

- Depends on story 29 (Pinia foundation and store conventions) — execute that
  sprint first.
- Submissions are per project; state must be scoped by slug so lists do not
  bleed across projects.
