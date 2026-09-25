---
story: Project Header Menu
created: 2026-09-25
---

## Description

The project page header is crowded. It carries a goals/priorities framing card,
a settings gear, the repo link and the project description, and everything the
project holds is stacked on one long page. Redesign the header into a lean
identity bar with a menu, so each area of a project has its own page.

The header keeps only the project's identity: name, status dot and the viewer's
role badge. Below it sits a menu with six items: **Dashboard, Requests, Stories,
Sprints, Roadmaps, Settings**. Each item is its own route under
`/projects/:slug`, so links, the back button and refresh keep the viewer's place.

- **Dashboard** is today's three-section board (requests on the left; stories
  and sprints on the right), unchanged.
- **Requests, Stories, Sprints** each show that one list full width, using the
  existing `SubmissionList`, `StoryList` and `SprintList` components.
- **Roadmaps** does not exist yet. The item works and opens a placeholder page
  saying roadmaps are coming. The feature itself is a later story.
- **Settings** becomes a page holding what the settings modal holds today
  (Project, Authorisation, Agent tokens). The gear button and the settings modal
  go away.

Goals, priorities, description and repo URL are no longer shown in the header.
They remain editable on the Settings page.

## Acceptance Criteria

- The project header shows the name, status dot and role badge, and nothing
  else: no goals/priorities card, no settings gear, no repo link, no description.
- A menu under the header lists Dashboard, Requests, Stories, Sprints, Roadmaps
  and Settings, in that order.
- Each menu item links to its own route: `/projects/:slug` (Dashboard),
  `/projects/:slug/requests`, `/projects/:slug/stories`, `/projects/:slug/sprints`,
  `/projects/:slug/roadmaps` and `/projects/:slug/settings`.
- The menu item for the current route is marked active (`aria-current="page"`),
  including on a cold deep-link or refresh.
- Dashboard shows the existing three-section board.
- Requests, Stories and Sprints each show only their list, full width.
- Roadmaps shows a placeholder stating roadmaps are coming; it makes no API call.
- Settings shows the Project, Authorisation and Agent tokens tabs as a page, with
  the same permissions as the modal today: a viewer who cannot update sees it
  read-only and never writes.
- Saving a changed slug on the Settings page moves to the new URL and stays on
  Settings.
- The header and menu are shared by all six pages; the project loads once, not
  once per page.
- The existing story detail (`/projects/:slug/stories/:storySlug`) and sprint
  detail (`/projects/:slug/sprints/:sprintSlug`) routes keep working.
- A project the viewer cannot see still shows the "No access" state on every
  menu route.
- The menu uses the shared CSS primitives (no bespoke per-item classes) and
  works at phone width without horizontal page scroll.
