---
story: Single Role Lookup Without N+1 Queries
created: 2026-09-24
---

## Description

Every list endpoint in the hub does a database round-trip per row to find out
the viewer's role on the project. Each policy (`ProjectPolicy`,
`UserStoryPolicy`, `SprintPolicy`, `SubmissionPolicy`) has its own private
`membership()` query, and `StoryCommentPolicy` and `ProjectResource` call
`Project::roleFor()`, which runs the same query. The `can` blocks on list
payloads run these checks for every row, and often lazy-load the row's
`project` first.

Measured on the story index: 3 extra queries per story (a `project` lazy load
plus two role lookups for `can.update` and `can.delete`). The answer is the same
for every row in the list, since it is one viewer on one project. The project
overview, sprint list, submission list and comment list are expected to show the
same pattern.

A product owner working in the dashboard should get fast list pages no matter
how large the backlog grows. Collapsing the five copies of the role query into
one shared lookup also removes duplicated authorisation logic.

## Acceptance Criteria

- The viewer's role on a project is resolved by one shared lookup, and
  every policy and `ProjectResource` uses it. The private `membership()` copies
  are removed.
- Within one request, the role for a given (user, project) is fetched from the
  database at most once, however many rows are presented.
- A change to membership within a request (attach, detach, or a role change via
  the members API) is reflected by any role check that follows it in the same
  request. There is no stale-role decision, and a test covers it.
- The number of queries on each list endpoint (projects, stories, sprints,
  submissions, story comments) does not grow with the number of rows. Each
  endpoint has a test comparing the query count for 1 row and for several rows.
- List endpoints do not lazy-load a row's `project`. A test with lazy loading
  prevented passes for each list.
- Authorisation behaviour is unchanged. The existing policy unit tests and
  controller feature tests pass without modification to their assertions.
- The agent surface (`/api/agent/*`) authorises exactly as before (owner's live
  role).
