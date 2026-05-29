---
sprint: Sprint Shaping and Approval UI
stories:
  - 12-sprint-shaping-and-approval-ui
status: in-progress
created: 2026-05-29
---

## Goal

Give humans the supervision-on-the-edge surface: review the sprints agents have shaped, tweak them, approve them in one click, inspect running sprints, and cancel when needed. The agent does the heavy lifting; the human reads, edits if needed, and approves. Builds on the Sprint API (story 11) and the dashboard patterns from story 10.

## Acceptance Criteria

- [ ] The project detail page's "Sprints" section lists sprints grouped by status: **Proposed**, **Approved / In progress**, and a **Recent** group for done/cancelled. Each row shows name, story count, status, who shaped it, when, and an "Open" link.
- [ ] A dedicated route `/dashboard/projects/:slug/sprints/:sprintSlug` shows the sprint: goal, acceptance criteria, tasks, linked stories (each click-through to its story edit view), and risks.
- [ ] That detail view is **editable**: the human can change name, goal, risks, and the acceptance-criteria and task items (each item is `{text, done}` — add, remove, edit text, toggle done) and save via `PATCH .../sprints/:sprintSlug`. Validation errors render inline.
- [ ] An "Approve" button is shown on sprints not yet approved/done/cancelled; clicking calls `PATCH .../approve` and reflects the new status without a full reload.
- [ ] A "Cancel" action (with confirmation) is shown on proposed and approved sprints; it calls `PATCH .../cancel`.
- [ ] No permission gating in the UI — sprints aren't shown to clients and agents don't use the dashboard, so admin/team users see all controls. (The API still blocks agents from approving at the token level, unchanged.)
- [ ] Styling uses the central BEM CSS (cards, lists, forms, buttons); no Tailwind, no new framework.
- [ ] Vitest component tests cover the grouped list, the detail/edit view (edit + save, inline error), and the approve/cancel actions with mocked APIs.

## Tasks

- [ ] Write tests then extend the Sprint API **index** payload with the shaper's name and a story count (eager-load `shapedBy`, `withCount('stories')`) so the list can render them. No `can` block — no UI gating.
- [ ] Write tests then implement `components/SprintList.vue` — fetches `/api/projects/:slug/sprints`, groups by status, renders rows; mount into ProjectDetail's "sprints" slot replacing the placeholder.
- [ ] Write tests then implement `views/SprintDetail.vue` at `/projects/:slug/sprints/:sprintSlug` — detail layout, editable fields incl. the `{text, done}` checklist editor, linked-story click-through, save via `apiPatch`, plus approve and cancel (with confirm).
- [ ] Add the `/projects/:slug/sprints/:sprintSlug` route to the dashboard router.
- [ ] Append BEM styles for the sprint list/detail/checklist editor to `resources/css/app.css`.

## Risks and Open Questions

- **The checklist editor is the heaviest piece.** Editing `{text, done}` lists (add/remove/edit/toggle items for both acceptance criteria and tasks) is more involved than plain text fields. If execution runs long, splitting the editable detail view from the read-only list into a follow-up is the natural cut line.
- **Editing is allowed in any status, not just proposed.** Per "don't add restrictions you didn't ask for", the sprint stays editable even after approval rather than locking — say the word if you want it frozen once approved.
- **Sprint slug binding.** The detail route loads by sprint slug scoped to the project, matching the API's `{sprint:slug}` routes.
