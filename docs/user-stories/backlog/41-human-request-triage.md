---
story: Human Request Triage
created: 2026-09-25
---

## Description

Triage is the product owner's call, but the dashboard can't do it: promoting, declining and linking
a request to its covering story only exist on the agent API. Every request therefore stays `new`
unless an agent steps in, which is backwards and leaves the queue unmanageable (hub request #5,
"organize requests").

This story brings triage to the human surface, with the same rules the agent surface already
enforces.

## Acceptance Criteria

- A product owner (and an admin) can set a request's status to `promoted` or `declined` from the
  requests page, and back to `new`.
- A product owner can link a request to one of the project's stories, change the link, or clear it,
  including after the request has left `new` (the `link` rule in `docs/system.md`).
- Developers and stakeholders see no triage controls, and the human API returns 403 when they try.
- A request that has left `new` can no longer be edited by its submitter (existing `update` rule),
  but its covering-story link stays editable by the product owner.
- The human API gains the triage fields; the authorization is the same per-field split the agent
  controller uses (`link` for `user_story_id`, `update` for the rest).
- Feature tests cover each role's reach on status changes and on linking, and linking a story from
  another project fails validation.
