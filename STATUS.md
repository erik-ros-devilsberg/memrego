# Status

Session log for the Devilsberg hub. Sprint-by-sprint state lives in
`docs/status.md`; the current-state system reference lives in `docs/system.md`.
This file is a running note of where a session left off.

## Last Session — 2026-07-22

- Wrapped the **Sprints Pinia Store** sprint (docs updated, story archived, plan
  deleted).
- Added the viewer's **project role** to `ProjectResource` and showed it as a
  chip in the `ProjectDetail` header; introduced shared `roles.js` labels.
  Fixed the chip contrast by making the base `.badge` use the card surface.
- Moved the shared modal close (X) from top-left to top-right.
- Shaped story 35 (comments + votes) into **two** sprints; executed the first,
  **Story Votes** (backend votes API + `VoteControl` in list and detail).
- Committed everything as `5a78ea2` (local only — push is blocked).

## Current Status

- On `main`, working tree clean as of the wrap-up commit.
- Backend + frontend test suites green (vote work: 41 backend in the story run,
  122 Vitest).

## In Progress

- **Story Votes** sprint (`docs/sprints/story-votes.md`) is `in-progress`.
  Code is done and tested but the sprint is **NOT** ready to wrap — leave it.

## What's Next

- Optional `/agile:review` on the votes work, then `/agile:wrap-sprint`.
- When wrapping: **do not archive** `35-story-comments-and-votes` — comments are
  the second sprint of that story.
- Shape + execute the **Story Comments** sprint (second half of story 35).
