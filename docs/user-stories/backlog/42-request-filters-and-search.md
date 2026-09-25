---
story: Request Filters and Search
created: 2026-09-25
---

## Description

A project's requests page is one flat list, newest first, with every body shown in full. As requests
pile up nothing can be found (hub request #5, "organize requests"). The human API already filters by
status and type; the page just doesn't use it, and there is no text search at all.

This story narrows the list on one project's requests page. Search across projects is story 44.

## Acceptance Criteria

- The requests page has filters for status (`new`, `promoted`, `declined`, all) and type (`bug`,
  `feature`, all). They combine.
- A search box matches the text in a request's title and body, case-insensitively, and combines with
  the filters.
- Filters and search are reflected in the URL, so a filtered view can be reloaded and shared.
- With no match, the page says so and offers to clear the filters (not "No requests yet").
- A non-product-owner still only sees their own requests; filters and search never widen that.
- The agent list endpoint accepts the same `status`, `type` and search parameters, and the hub CLI's
  `submissions list` exposes them as options.
- Feature tests cover each filter, search, the combination, and the own-requests limit under
  search; component tests cover the filter controls and the URL round trip.
