---
sprint: Story Votes
stories:
  - 35-story-comments-and-votes
status: in-progress
created: 2026-07-22
---

## Goal

Stakeholders cannot author the backlog, so they need another way to influence
priority. This sprint lets any human project member cast a single up or down
vote on a user story — switchable and withdrawable — with up and down counts
visible in the story list and on the detail view. It gives product-owners a
direct read on priority sentiment from the people closest to the work. Comments
are the second half of story 35 and ship in a separate follow-up sprint.

## Acceptance Criteria

- [x] A `story_votes` table records one row per (story, user) with a direction
      (up or down); a unique constraint makes a second vote by the same user on
      the same story replace the first, never duplicate.
- [x] A human member of a project can cast an up or down vote on any visible
      story in that project via the API; a non-member gets 404 (existence is not
      leaked), matching the story-visibility rule.
- [x] Re-voting the same direction is idempotent; voting the opposite direction
      switches the vote; a withdraw removes it entirely.
- [x] The story payload (list and detail) carries `up_votes`, `down_votes`, and
      the viewer's own `my_vote` (`up`, `down`, or null), computed without an
      N+1 across the list.
- [x] Agent tokens cannot vote: the vote routes live on the session-only human
      surface, so a token-bearing request is rejected — there is no agent vote
      route. (Same enforcement as sprint approval.)
- [x] `StoryList` rows and the `StoryEdit` detail view show up/down counts and an
      up/down control that highlights the viewer's current vote; clicking folds
      the fresh counts back through the stories store with no reload.
- [x] Deleting a vote (clicking the active direction again) withdraws it; no
      confirm dialog is needed — a vote is not a destructive content action.

## Tasks

- [x] Write tests for the `story_votes` migration/model: unique (story, user),
      value constraint, cascade on story/user delete.
- [x] Write tests for `StoryVoteController`: create, switch, idempotent re-vote,
      withdraw, non-member 404, and a session-only route rejecting a token.
- [x] Write tests asserting the story resource exposes `up_votes`, `down_votes`,
      and per-viewer `my_vote` on both index and show.
- [x] Implement the `story_votes` migration, `StoryVote` model, and `UserStory`
      votes relation with aggregate count helpers.
- [x] Implement `StoryVoteController` (`vote` upsert + `withdraw`) and the
      session-only nested routes; extend `UserStoryController::present` with the
      three vote fields (eager-loaded to avoid N+1).
- [x] Write Vitest specs for the stores/`VoteControl` logic: vote/withdraw fold
      counts, control reflects `my_vote`.
- [x] Implement a shared `VoteControl.vue` (up/down buttons + counts, reusing
      `.btn`/`.badge`), add `vote`/`withdrawVote` store actions, and mount the
      control in `StoryList` rows and `StoryEdit`.

## Risks and Open Questions

- Story 35 is delivered across two sprints (votes now, comments next). Do not
  archive `35-story-comments-and-votes` when wrapping this sprint — leave it in
  the backlog until the comments sprint completes, then wrap once.
- `my_vote` is viewer-specific, so the votes relation must be constrained to the
  current user when loading a list — eager-load the aggregate counts plus the
  viewer's own vote, not every vote.
- Votes are allowed on any visible story regardless of status (including
  done/archived). If sentiment should be frozen on closed stories, say so — the
  default here is no status restriction.
