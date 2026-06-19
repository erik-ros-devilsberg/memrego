---
story: Sprint shaping and approval UI
created: 2026-05-22
---

## Description

Humans need a place to review and approve sprints proposed by agents, and to inspect sprints already running. This is the supervision-on-the-edge surface: the agent does the heavy lifting (shaping), the human spends a minute reading and clicking "approve".

This lives under the project detail page as a "Sprints" section and a dedicated `/dashboard/projects/:slug/sprints` and `/dashboard/projects/:slug/sprints/:sprintSlug` route.

## Acceptance Criteria

- The project detail page shows a Sprints section listing sprints grouped by status: Proposed (needs your review), Approved/In progress, and a "Recent" list of done/cancelled.
- The sprint list shows: name, story count, status, who shaped it, when, and an "Open" link.
- The sprint detail view shows: goal, full acceptance criteria, full task list, linked stories (with click-through), risks/open questions.
- For sprints in `proposed` status, an "Approve" button is visible to admin/team roles (not clients, not agents). Clicking approves the sprint via the API.
- For approved/in-progress sprints, individual acceptance-criteria and task checkboxes reflect current state (read-only in this story — updates come from the API in story 13).
- A "Cancel" action is available on proposed and approved sprints (requires confirmation).
- Styling uses the central BEM CSS.
- Tests: component tests for the list, the detail view, and the approve/cancel actions.
