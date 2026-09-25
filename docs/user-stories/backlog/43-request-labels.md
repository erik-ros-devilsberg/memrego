---
story: Request Labels
created: 2026-09-25
---

## Description

Status and type don't say what a request is about. Related requests (e.g. several about sprints, or
about layout) can't be grouped (hub request #5, "organize requests"). Labels let the product owner
tag requests by topic and view one topic at a time.

## Acceptance Criteria

- Each project has its own set of labels (a name, optionally a colour). The product owner creates,
  renames and deletes them; deleting a label goes through `ConfirmDialog` and removes it from every
  request.
- A request can carry any number of the project's labels. The product owner adds and removes them
  on the requests page.
- Labels show on each request in the list.
- The requests page can filter by label, combining with the status, type and search filters from
  story 42.
- The agent API can list a project's labels and set a request's labels, and the hub CLI exposes
  both (so `routes.json` and its tests are updated).
- A label from another project can never be attached (validation error).
- Feature tests cover label management per role, attaching and detaching, the cross-project guard
  and the label filter.

## Open questions

- May submitters label their own requests, or only the product owner? Assumed: product owner only.
- Are labels also wanted on stories later? If so, the data model should allow it now.
