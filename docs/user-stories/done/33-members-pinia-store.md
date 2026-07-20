---
story: Project members Pinia store
created: 2026-07-19
---

## Description

Following the store pattern established in story 29, give a project's **members**
(the `project_user` roster) their own Pinia store. Today `ProjectMembers.vue`
fetches `/api/projects/{slug}/members` into a local ref and invites/removes/role
changes patch only that local copy. Move this to a per-project store so the
roster is a single source of truth — and so anything else that needs to know a
project's people (e.g. an owner column elsewhere) can read it consistently.

## Acceptance Criteria

- A `members` Pinia store keyed by project slug, following story 29's
  conventions.
- Actions cover load (cached per slug), invite/add, role update, and remove;
  each mutates store state so the roster reflects changes without a reload.
- `ProjectMembers.vue` reads/writes through the store, not direct API calls.
- The `can_manage` and `assignable_roles` meta from the members endpoint are
  preserved in the store and drive the editable-vs-read-only view and the role
  picker as they do today.
- The remove flow still routes through the shared `ConfirmDialog` before the
  store action fires; the last-product-owner guard's 422 surfaces unchanged.
- Loading/error states are handled; existing behaviour is unchanged and tests
  are green, with new store tests for the actions.
- No backend change.

## Notes

- Depends on story 29.
- Members are per project; key the store's state by slug.
- "Member" here is the `project_user` pivot (a user plus their per-project
  role), not the global user account.
