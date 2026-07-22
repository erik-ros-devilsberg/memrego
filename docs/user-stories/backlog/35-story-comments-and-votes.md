---
story: Story Comments and Votes
created: 2026-07-22
---

## Description

A stakeholder cannot author or edit user stories — their contribution channel
is submitting requests. To finish the stakeholder experience, they need a way
to weigh in on the backlog itself: comment on other people's user stories and
signal support with an up or down vote. This gives product-owners a clear read
on what the people closest to the work actually want prioritised.

Comments and votes belong to any human member of the project (stakeholders,
developers, product-owners alike), not agents — an agent token pulls and pushes
work, it does not opine. A vote is a single up/down signal per person per story
that can be changed or withdrawn; the story shows its up and down counts so
priority sentiment is visible at a glance.

## Acceptance Criteria

- Any human member of a project can add a comment to any user story in that
  project; non-members cannot (they cannot see the project at all).
- A comment records its author and creation time and is visible to every member
  of the project. Comments are shown newest-relevant order on the story view.
- A member can delete their own comment; a product-owner (and admin) can delete
  any comment on their project. Deletion routes through the shared confirm
  dialog, never a bare button.
- Any human member can cast one vote per story — up or down — and can switch
  their vote or remove it entirely. A member's current vote is reflected in the
  UI so they know what they cast.
- The story shows separate up and down vote counts wherever the story is listed
  and on the story detail view.
- Agent tokens cannot comment or vote — these are human-only actions, enforced
  server-side the same way sprint approval is.
- Comments and votes are scoped to the story's project and obey the existing
  view rules: no cross-project reach, and everything stays behind auth.
