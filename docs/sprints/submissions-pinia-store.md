---
sprint: Submissions Pinia Store
stories:
  - 30-submissions-pinia-store
status: planned
created: 2026-07-19
---

## Goal

Submissions (feature requests / bug reports) are fetched and mutated
independently by `SubmissionList.vue` and `SubmissionForm.vue`, so a created or
edited request only updates the surface that holds the callback. This sprint
gives submissions a per-project Pinia store following the story-29 pattern, so a
project's requests are one source of truth.

## Acceptance Criteria

- [ ] A `submissions` Pinia store keyed by project slug, following the story-29
      conventions.
- [ ] Actions cover `load` (cached per slug), `create`, and `update`; each
      mutates store state so the list reflects changes without a reload.
- [ ] `SubmissionList.vue` and `SubmissionForm.vue` read/write through the store,
      not direct `apiGet`/`apiPost`/`apiPatch`
      (`/api/projects/{slug}/submissions[/{id}]`).
- [ ] Per-row `can` flags and any list `meta` are preserved from the resource.
- [ ] Creating a submission (including one with no body — description is
      optional) appears in the list immediately; editing updates it in place.
- [ ] Loading/error states are handled; existing behaviour is unchanged.
- [ ] No backend change.

## Tasks

- [ ] Write tests for the submissions store: `load` caches per slug, `create`
      and `update` mutate the slug's list, switching slug does not cross-
      contaminate.
- [ ] Update `SubmissionList`/`SubmissionForm` specs to assert they read/write
      via the store.
- [ ] Implement `resources/dashboard/stores/submissions.js` keyed by slug.
- [ ] Refactor `SubmissionList.vue` and `SubmissionForm.vue` onto the store.
- [ ] Run `npm run test:vue` for the affected specs and get them green.

## Risks and Open Questions

- Depends on story 29 (Pinia foundation and store conventions) — execute that
  sprint first.
- Submissions are per project; state must be scoped by slug so lists do not
  bleed across projects.
