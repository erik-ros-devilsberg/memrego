---
story: Project goals and priorities
created: 2026-05-22
---

## Description

A project captures its **goals** — the long-term objectives it is steering toward — and its **priorities** — what matters right now. Both are prose, human-authored, and change rarely. They sit above the story/sprint layer: they are the *why*, not the work.

Agents read them as direction when deciding what to shape and execute next. Humans use them to communicate intent without rewriting every story. They are not OKRs, not tasks, and not tracked — nothing about them has a lifecycle, a status, or a completion state. They are two fields on a project.

This is the last MVP story — once goals and priorities are on the project and readable via the API, the agentic loop can run end-to-end.

## Acceptance Criteria

### Storage

- Two nullable markdown `text` columns on the `projects` table: `goals` and `priorities`. One migration, no new tables.

### API

- Both fields are part of the existing project resource. `GET /api/projects/{slug}` returns them; there are no `/goals` or `/priorities` endpoints.
- Both are writable through the existing project update endpoint, governed by the existing project policy — the product owner may write, everyone else reads. No new policy.
- Agents read them via the existing project read path. No new token abilities.

### Dashboard

- The header carries a compact readout on its right, opposite the project name — not a full-width block, and not a card in the two-column section board. It replaces the placeholder story 27 shipped.
- The readout shows whichever exists: goals if present, otherwise priorities.
- **The readout must never stretch the header.** It is bounded — long text truncates or clamps rather than growing the masthead. A project with a paragraph of goals and a project with none must produce the same header height.
- Clicking it opens a modal using the shared `.modal-overlay` / `.modal` shell — no bespoke variant. The product owner edits both fields there; everyone else sees the full text read-only.
- The readout has an empty state that leaves the header height unchanged. For a product owner it is the way in to the modal.

### Tests

- Backend: the two fields round-trip through the project resource; a product owner can write them; a developer, stakeholder, and agent token cannot.
- Frontend: per the repo convention, Vue tests cover JavaScript only — the modal's load/save path and its read-only branch. Layout and truncation are verified in the browser.

## Notes

Rewritten 2026-07-17. The previous version specified a `project_goals` table with `status` (`active`/`achieved`/`dropped`) and `order`, full CRUD endpoints for goals, a JSON-column priorities array with a replace-all `PUT`, dedicated policies, and per-resource agent abilities. That was invented complexity — a lifecycle, an ordering, and two API surfaces for what is prose that someone edits a few times a year. It is gone. If a goal ever genuinely needs identity — something pointing at it by FK, or a query across projects — promote it to a table then, against a real requirement.
