---
story: Submission Story Linkage
created: 2026-09-02
---

## Description

Promoting a submission currently only flips its status to `promoted`. Nothing
records which user story actually covers the request, so the connection between
what someone asked for and what got built lives only in the triager's head. A
submitter cannot see what happened to their request, and a product owner cannot
tell a promoted submission from an abandoned one.

Give a submission an optional link to the user story that covers it. The link is
set at triage time, alongside the status change. A submission is still never a
backlog item — it keeps its own identity as a record of what someone asked for,
and it must outlive the story it points at. Deleting or archiving the covering
story never deletes the submission.

This reverses the note in story 16, which said linkage would arrive as a
many-to-many pivot. One covering story per submission is the shape that matches
how triage actually works: one request, one story that answers it. Several
submissions may point at the same story.

## Concepts

- **Covering story** — the user story that answers a promoted submission. Optional
  and nullable; a submission may be `promoted` before its story exists, and a
  `declined` or `new` submission has none.

## Acceptance Criteria

- `submissions` gains a nullable `user_story_id` FK with `nullOnDelete`, so a hard
  row delete of the story leaves the submission standing with a null link.
- Archiving a story (status `archived`, the destroy endpoint's actual behaviour)
  leaves the link intact — an archived covering story still shows as the answer.
- `Submission::userStory()` belongsTo relation; `UserStory::submissions()` hasMany
  inverse. `user_story_id` is fillable.
- The agent update endpoint accepts `user_story_id` alongside `status`. The value
  must be a story in the *same project* as the submission — a story from another
  project is a 422, and must not leak whether that story exists.
- Passing `user_story_id: null` clears the link without touching status.
- Linking does not force a status change, and promoting does not require a link.
  The two are set independently in one request or separately.
- Submission payloads expose the covering story as a nested `{slug, title, status}`
  block (null when unlinked), so a client can render and route to it without a
  second call. Eager-loaded — no N+1 on index.
- The dashboard's submission list and detail show the covering story as a link to
  the story edit view when one is set. Read-only: setting the link is triage, and
  the human surface has no triage yet (see below).
- Tests cover: linking on promote, linking without a status change, clearing the
  link, a cross-project story rejected 422, a hard-deleted story leaving the
  submission with a null link, an archived story keeping the link, and the nested
  block appearing on index and show without extra queries.

## Out of scope

- **Human triage.** The human API is still capture-only, so today the link can
  only be set through an agent token. That is a real gap — the product owner
  should be able to triage from the dashboard — but it is its own story, not this
  one. This story builds the field and the agent path.
- **Auto-creating a story from a submission.** Promotion still does not generate a
  `UserStory`; someone writes it, then points the submission at it.
- **Back-propagating story status onto the submission.** The submission keeps its
  own `new|promoted|declined`; it does not turn `done` when the story does.
