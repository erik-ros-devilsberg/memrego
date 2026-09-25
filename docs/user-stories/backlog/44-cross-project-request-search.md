---
story: Cross-Project Request Search
created: 2026-09-25
---

## Description

Someone working on several projects has to open each project's requests page to find one request
(hub request #5, "organize requests"). One search across every project they can see saves that
round trip.

Depends on story 42 (the per-project search defines the matching rules this reuses).

## Acceptance Criteria

- A search on the Overview matches request titles and bodies across every project the user can see,
  with the same matching rules as story 42.
- Each result shows the project name, type, status and title, and opens the request on its
  project's requests page.
- Per project, the user only finds what they would see on that project's page: a product owner
  sees all requests, anyone else only their own.
- Projects the user has no role on never appear in results (admins see all).
- Feature tests cover the visibility rules above, including a user with different roles on two
  projects.

## Open questions

- Is this needed on the agent surface too? A token is usually scoped to one project, so assumed not.
