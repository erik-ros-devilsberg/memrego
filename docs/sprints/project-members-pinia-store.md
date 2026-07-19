---
sprint: Project Members Pinia Store
stories:
  - 33-members-pinia-store
status: in-progress
created: 2026-07-19
---

## Goal

A project's members (the `project_user` roster) are fetched into a local ref in
`ProjectMembers.vue`, and invite/remove/role changes patch only that local copy.
This sprint gives members a per-project Pinia store following the story-29
pattern, so the roster is one source of truth that any surface needing a
project's people can read consistently.

## Acceptance Criteria

- [x] A `members` Pinia store keyed by project slug, following the story-29
      conventions.
- [x] Actions cover `load` (cached per slug), `invite` (add), and `remove`; each
      mutates store state so the roster reflects changes without a reload. (No
      role-update action — the roster shows the role read-only; no UI changes it.)
- [x] `ProjectMembers.vue` reads/writes through the store, not direct API calls
      (`/api/projects/{slug}/members[/{userId}]`).
- [x] The `can_manage` and `assignable_roles` meta are preserved in the store
      and still drive the editable-vs-read-only view and the role picker.
- [x] The remove flow still routes through the shared `ConfirmDialog` before the
      store action fires; the last-product-owner guard's 422 surfaces unchanged.
- [x] Loading/error states are handled; existing behaviour is unchanged (the
      component spec passes as-is).
- [x] No backend change.

## Tasks

- [x] Write tests for the members store: `load` caches/de-dupes per slug, buckets
      independent, meta retained, `invite` inserts name-sorted, `remove` drops,
      a rejected remove propagates (last-owner 422).
- [x] Confirm the `ProjectMembers` spec still holds via the store and the
      confirm-before-remove flow (it passes unchanged).
- [x] Implement `resources/dashboard/stores/members.js` keyed by slug.
- [x] Refactor `ProjectMembers.vue` onto the store.
- [x] Run `npm run test:vue` (all 104 pass) and `npm run build` (compiles).

## Risks and Open Questions

- Depends on story 29 (Pinia foundation and store conventions) — execute that
  sprint first.
- A "member" is the `project_user` pivot (user + per-project role), not the
  global user account; keep that distinction in the store's shape.
