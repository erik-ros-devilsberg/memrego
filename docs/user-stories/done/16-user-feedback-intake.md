---
story: User feedback intake (feature requests and bug reports)
created: 2026-07-02
---

## Description

Right now users tell Erik what they need — feature requests and bug reports — over WhatsApp. That is unmanaged, unsearchable, and easy to lose. This story replaces WhatsApp with a structured intake path inside the hub.

The core rule from agile: **anyone can submit, but only the product owner prioritizes.** Stakeholders submit raw wishes and bug reports into a dedicated **intake queue**. That queue is deliberately separate from the curated user-story backlog — raw submissions must never pollute shaped, prioritized work.

A submission is raw input — a title and a description. It is not a user story and has no acceptance criteria.

This is the intake stage the agile flow currently skips: today stories appear directly in the backlog with no way for a non-owner to contribute. This story adds that missing front door — the capture side only.

## Concepts

- **Submission** — a raw request or bug report. Type is either `feature` or `bug`.
- **Intake queue** — the list of submissions. Separate storage from user stories; a submission is never a backlog item.

## Acceptance Criteria

- A `submissions` table exists: `id`, `project_id` (FK), `user_id` (FK, the submitter), `type` (enum: `feature`, `bug`), `title`, `body` (markdown), `status` (default `new`), timestamps.
- REST endpoints under `/api/projects/{slug}/submissions`:
  - `POST` — a stakeholder member of the project creates a submission. `type`, `title`, `body` required. Status defaults to `new`.
  - `GET` (index) — the product owner sees all submissions for the project; a stakeholder sees only their own. Filterable by `status` and `type`.
  - `GET /{id}` — same visibility rules as index.
  - `PATCH /{id}` — the submitter may edit their own submission while it is still `new`; the product owner may edit any `new` submission. A non-`new` submission is read-only.
- Dashboard UI:
  - Stakeholders get a simple "Request a feature / Report a bug" form on the project detail page (story 08) and a list of their own submissions with current status.
- Tests cover: submission creation by a stakeholder; a stakeholder can see only their own; the product owner sees all; a stakeholder cannot view another user's submission; a submitter can edit only while `new`; a non-member cannot access the project's submissions.

## Out of scope

- **Triage.** Promoting a submission into a backlog `UserStory` and declining a submission (with reason) are deliberately excluded from this story. The intake capture path is built here; triage is a separate, later story.
- **Submission ↔ story linkage.** There is no one-to-one relationship between a request and a story; if triage adds linkage later it will be a many-to-many pivot, not a column on `submissions`.

## Notes / open decisions

- **Backlog target is the DB resource, not markdown.** When triage is eventually built, it will create a `UserStory` record (story 09), not a file in `docs/user-stories/backlog/`. The markdown backlog remains the agile-plugin authoring path for Erik.
- **Future, not built here:** triage (promote/decline), story linkage, in-app/email notifications, agents proposing submissions, and automated bug reports (crash/error pipelines). All plausible later extensions; nothing in this design forbids them.
