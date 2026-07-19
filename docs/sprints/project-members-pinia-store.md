---
sprint: Project Members Pinia Store
stories:
  - 33-members-pinia-store
status: planned
created: 2026-07-19
---

## Goal

A project's members (the `project_user` roster) are fetched into a local ref in
`ProjectMembers.vue`, and invite/remove/role changes patch only that local copy.
This sprint gives members a per-project Pinia store following the story-29
pattern, so the roster is one source of truth that any surface needing a
project's people can read consistently.

## Acceptance Criteria

- [ ] A `members` Pinia store keyed by project slug, following the story-29
      conventions.
- [ ] Actions cover `load` (cached per slug), invite/add, role `update`, and
      `remove`; each mutates store state so the roster reflects changes without
      a reload.
- [ ] `ProjectMembers.vue` reads/writes through the store, not direct API calls
      (`/api/projects/{slug}/members[/{userId}]`).
- [ ] The `can_manage` and `assignable_roles` meta are preserved in the store
      and still drive the editable-vs-read-only view and the role picker.
- [ ] The remove flow still routes through the shared `ConfirmDialog` before the
      store action fires; the last-product-owner guard's 422 surfaces unchanged.
- [ ] Loading/error states are handled; existing behaviour is unchanged.
- [ ] No backend change.

## Tasks

- [ ] Write tests for the members store: `load` caches per slug; invite,
      role update, and remove mutate the slug's roster; meta is retained.
- [ ] Update `ProjectMembers` spec to assert it reads/writes via the store and
      that the confirm-before-remove flow still holds.
- [ ] Implement `resources/dashboard/stores/members.js` keyed by slug.
- [ ] Refactor `ProjectMembers.vue` onto the store.
- [ ] Run `npm run test:vue` for the affected spec and get it green.

## Risks and Open Questions

- Depends on story 29 (Pinia foundation and store conventions) — execute that
  sprint first.
- A "member" is the `project_user` pivot (user + per-project role), not the
  global user account; keep that distinction in the store's shape.
