---
story: User feedback intake (feature requests and bug reports)
created: 2026-07-02
---

## Description

Right now users tell Erik what they need — feature requests and bug reports — over WhatsApp. That is unmanaged, unsearchable, and easy to lose. This story replaces WhatsApp with a structured intake path inside the hub.

The core rule from agile: **anyone can submit, but only the product owner prioritizes.** Clients submit raw wishes and bug reports into a dedicated **intake queue**. That queue is deliberately separate from the curated user-story backlog — raw submissions must never pollute shaped, prioritized work. The product owner triages the queue and either **promotes** a submission into a real backlog `UserStory` or **declines** it.

A submission is raw input — a title and a description. It is not a user story and has no acceptance criteria. Promotion is the moment a raw wish becomes a product-owner-owned backlog story; the product owner can edit the wording during promotion so the resulting story is properly framed.

This is the intake stage the agile flow currently skips: today stories appear directly in the backlog with no way for a non-owner to contribute. This story adds that missing front door.

## Concepts

- **Submission** — a raw request or bug report awaiting triage. Type is either `feature` or `bug`.
- **Intake queue** — the list of submissions awaiting triage. Separate storage from user stories; a submission is never a backlog item until promoted.
- **Triage** — the product owner reviewing a submission and deciding its fate: promote, decline, or leave `new` for later.
- **Promotion** — creating a backlog `UserStory` (story 09 resource, status `backlog`) from a submission and linking the two.

## Acceptance Criteria

- A `submissions` table exists: `id`, `project_id` (FK), `user_id` (FK, the submitter), `type` (enum: `feature`, `bug`), `title`, `body` (markdown), `status` (enum: `new`, `declined`, `promoted`), `decline_reason` (nullable), `promoted_story_id` (nullable FK to `user_stories`), timestamps.
- REST endpoints under `/api/projects/{slug}/submissions`:
  - `POST` — a client member of the project creates a submission. `type`, `title`, `body` required. Status defaults to `new`.
  - `GET` (index) — the product owner sees all submissions for the project; a client sees only their own. Filterable by `status` and `type`.
  - `GET /{id}` — same visibility rules as index.
  - `PATCH /{id}` — the submitter may edit their own submission while it is still `new`; the product owner may edit any. A promoted or declined submission is read-only.
  - `POST /{id}/decline` — product owner only. Sets status `declined` and records `decline_reason`. Notifies the submitter (in-app is enough; email optional).
  - `POST /{id}/promote` — product owner only. Creates a `UserStory` in this project with status `backlog`, copying `title`/`body` (both editable in the request payload so the owner can reframe). Sets submission status `promoted` and stores `promoted_story_id`. Idempotent: a submission can be promoted at most once.
- A client can never promote, decline, or reorder anything — those are product-owner-only actions. A client can only create submissions and view/edit their own while `new`.
- Dashboard UI:
  - Clients get a simple "Request a feature / Report a bug" form on the project detail page (story 08) and a list of their own submissions with current status.
  - The product owner gets a triage view: the intake queue for a project, with per-submission promote/decline actions. Promote opens a small editor pre-filled with the submission's title/body so the owner can reframe before it becomes a story.
- Tests cover: submission creation by a client; client can see only their own; product owner sees all; promote creates a linked backlog `UserStory` and flips status to `promoted`; decline records a reason; double-promote is rejected; client is forbidden from promote/decline.

## Notes / open decisions

- **Backlog target is the DB resource, not markdown.** Promotion creates a `UserStory` record (story 09), not a file in `docs/user-stories/backlog/`. The markdown backlog remains the agile-plugin authoring path for Erik; user-submitted work flows through the DB resource.
- Priority/ordering of the resulting backlog story is left to the product owner via the existing user-story resource — this story does not add a new prioritization mechanism.
- **Future, not built here:** agents proposing submissions and automated bug reports (crash/error pipelines) are a plausible later extension. Out of scope for this story; nothing in the design forbids adding them later.
