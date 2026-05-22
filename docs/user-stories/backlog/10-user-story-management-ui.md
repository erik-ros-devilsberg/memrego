---
story: User story management UI
created: 2026-05-22
---

## Description

A UI inside the dashboard for humans to write, edit, and triage user stories per project. This lives under the project detail page (story 08) as the "User stories" section, plus a dedicated `/dashboard/projects/:slug/stories` route for fuller management.

Stories are mostly markdown text, so the editor needs to handle markdown well — a simple textarea with preview is acceptable for MVP; we are not building a rich WYSIWYG.

## Acceptance Criteria

- On the project detail page, the User stories section shows the project's backlog and in-flight stories (status != `archived` and != `done` by default, with a toggle to include done/archived).
- A "New story" button opens a form (in a modal or a dedicated route) with fields: title, slug (auto-suggested from title, editable), description (markdown textarea with live preview), acceptance criteria (markdown textarea), status (default `backlog`).
- The form submits to `POST /api/projects/:slug/stories`. Validation errors are shown inline.
- Each story row supports inline edit of status (quick transitions) and a click-through to a full edit view.
- The full edit view supports updating all fields and deleting the story (with a confirmation).
- All interactions respect the project policy — clients/team members who cannot edit see read-only views.
- Styling uses the central BEM CSS (forms, cards, modals).
- Tests: component tests for the list, the new-story form, and the edit view with mocked APIs.
