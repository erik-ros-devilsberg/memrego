---
sprint: Project Authorisation Tab
stories:
  - 28-project-settings-modal
status: planned
created: 2026-07-18
---

## Goal

Give the project settings modal its second tab: manage the humans on a project
and their roles. Product-owners run their own team of developers and
stakeholders; admins have unrestricted reach. This is the first UI surface for
the `project_user` pivot, which today has no management endpoint.

## Acceptance Criteria

- [ ] A new `Authorisation` tab in the project modal lists current members with
      name and role (`product-owner`, `developer`, `stakeholder`).
- [ ] An admin can add any user to the project, change any member's role
      (including granting `product-owner`), and remove any member.
- [ ] A product-owner can add and remove `developer` and `stakeholder` members on
      their own project only.
- [ ] A product-owner is not offered a `product-owner` option in the UI, and the
      API rejects a product-owner's attempt to grant/assign `product-owner` (403).
- [ ] A product-owner cannot change or remove another `product-owner` (403).
- [ ] Developers and stakeholders cannot mutate membership; the tab is read-only
      or hidden for them.
- [ ] The role is displayed and stored as `stakeholder` (no "client" relabelling).
- [ ] Membership changes reflect in the tab without a page reload.

## Tasks

- Write tests for a new membership policy/endpoints covering each actor:
  admin (any role incl. product-owner), product-owner (developer/stakeholder
  only, blocked from product-owner and from touching other owners), and
  developer/stakeholder (forbidden). Test authenticated and unauthenticated.
- Write tests that assign, change-role, and remove produce the right
  `project_user` pivot state and reject invalid roles.
- Implement a membership API nested under a project (index/store/update/destroy
  against the pivot), returning a member resource with name + role + `can` hints.
- Implement authorisation for it — a policy (or gate) enforcing the admin vs
  product-owner rules above, reusing the pivot-role lookup pattern from the
  existing policies.
- Implement the `Authorisation` tab UI in `ProjectModal.vue`: member list, an
  add-member control (user picker + role select constrained by the actor), role
  change, and remove — driven by `can` hints so options match the actor's reach.
- Extend the Vitest suite for the constrained role options and the read-only
  rendering for non-managers.

## Risks and Open Questions

- Adding a member needs a user picker. For an internal tool, listing selectable
  users may need a lightweight users index endpoint (admins/product-owners only)
  — confirm whether one exists or add a minimal, authorised one.
- Guard against a project losing its last product-owner (admin removing/demoting
  the only owner). Decide whether to block it or allow it (admin can always
  re-grant). Prefer blocking removal of the last owner.
- Keep the member resource lean; do not leak users the actor should not see.
