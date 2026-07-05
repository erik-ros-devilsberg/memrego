---
sprint: Submission Intake
stories:
  - 16-user-feedback-intake
status: planned
created: 2026-07-05
---

## Goal

Give non-owners a structured front door into the hub, replacing unmanaged WhatsApp requests. Stakeholders submit raw feature requests and bug reports into a per-project intake queue kept separate from the curated backlog, and see the requests they have submitted. This is the capture side only — triage (promote/decline) and any submission↔story linkage are out of scope, reserved for a later story.

## Acceptance Criteria

- [ ] A `submissions` table exists with columns: `id`, `project_id` (FK), `user_id` (FK, submitter), `type` (enum `feature`|`bug`), `title`, `body` (markdown text), `status` (default `new`; further lifecycle states arrive with a future triage story), and timestamps. No `promoted_story_id` and no `decline_reason`.
- [ ] `POST /api/projects/{slug}/submissions` — a `stakeholder` (or `product-owner`/admin) member creates a submission; `type`, `title`, `body` required; status defaults to `new`; `user_id` set to the caller. A non-member gets 404 (project not visible); a member without submit rights gets 403.
- [ ] `GET /api/projects/{slug}/submissions` — the product owner (and admin) sees all submissions for the project; a stakeholder sees only their own. Supports `?status=` and `?type=` filters.
- [ ] `GET /api/projects/{slug}/submissions/{id}` — same visibility rules; a stakeholder requesting another user's submission gets 404.
- [ ] `PATCH /api/projects/{slug}/submissions/{id}` — the submitter may edit `title`/`body`/`type` only while status is `new`; the product owner may edit any `new` submission. A non-`new` submission is read-only (returns 403/422).
- [ ] API responses carry a `can` block (per existing controller convention) so the UI renders read-only vs actionable states from policy rather than re-deriving them.
- [ ] On the project detail page (story 08), a submit-capable member sees a "Request a feature / Report a bug" form (type toggle, title, body) that POSTs a submission and, on success, clears and shows the new item in their list.
- [ ] A stakeholder sees a list of their own submissions with type, title, and current status. Items still `new` are editable in place; a non-`new` item is read-only. The form and list render only for roles that may use them, gated on the API `can` block.

## Tasks

- [ ] Write API tests for: stakeholder creates a submission; stakeholder sees only own, product owner sees all; status/type filters; submitter can edit only while `new`; a non-`new` submission is read-only; stakeholder cannot view another user's submission (404); non-member gets 404.
- [ ] Implement the `create_submissions_table` migration.
- [ ] Implement the `Submission` model (fillable, `SubmissionStatus`/`SubmissionType` constants, `project`/`submitter` relations) and a factory.
- [ ] Implement `SubmissionPolicy` mirroring the `membership()` helper pattern: `view`/`viewAny` (member, own-vs-all enforced in controller), `create` (stakeholder+), `update` (owner-of-`new`, or product-owner on any `new`), with `before()` admin bypass.
- [ ] Implement `SubmissionController` (index/show/store/update) plus `StoreSubmissionRequest`/`UpdateSubmissionRequest`, following the nested-resource + `guardProjectVisible` + `present()` conventions from `UserStoryController`.
- [ ] Register routes under `/api/projects/{project:slug}/submissions` with scoped bindings, mirroring the sprint route block (no custom actions).
- [ ] Write Vitest tests for the submission form and the stakeholder submissions list (permission-gated rendering; edit-while-`new`).
- [ ] Implement a `SubmissionForm` component (type toggle + title + body) wired to the create endpoint.
- [ ] Implement a `SubmissionList` component showing the caller's own submissions with status, inline edit while `new`.
- [ ] Wire both into `ProjectDetail.vue` as a role-appropriate section slot, matching the existing story/sprint section pattern. Style with existing BEM CSS tokens (brand dark theme) — no new design system.

## Risks and Open Questions

- **Triage is out of scope.** No promote/decline endpoints or product-owner queue UI. Submissions only ever reach status `new`; lifecycle states and any story linkage arrive with a future triage story.
- **No one-to-one submission↔story link.** Future linkage, if built, belongs in a many-to-many pivot decided by the triage story — not a column on `submissions`.
- **Enum storage.** Follow the existing convention (string columns + PHP status classes like `UserStoryStatus`) rather than native DB enums.
