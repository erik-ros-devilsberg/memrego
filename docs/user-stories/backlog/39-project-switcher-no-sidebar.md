---
story: Project Switcher Replaces the Sidebar
created: 2026-09-25
---

## Description

With the project menu in the header (story 38), the left sidebar mostly
duplicates navigation: a logo, an Overview link, a list of every project, the
admin "+ Add project" button, and the user's name with Log out. Drop the
sidebar entirely and fold what it carries into the header row, so the page
gets the full width.

The header row becomes:

- **Logo** on the far left. Clicking it goes to the Overview. It replaces the
  sidebar's Overview link.
- **Project name**, status dot and role badge, as today.
- **A "Change" button** next to the project name. It opens a custom-styled
  dropdown panel listing the projects the viewer can see; picking one switches
  to that project. For admins the panel ends with "+ Add project", which opens
  the existing create modal. This is a designed popover in the dashboard's
  look, **not** a native `<select>`.
- **The user's name and Log out** on the right.

The project menu (Dashboard, Requests, ...) stays directly below this row.

The Overview page has no project, so it shows the same header row without the
project name, status and role: logo, the Change button (as the way into a
project), and the user's name with Log out.

## Acceptance Criteria

- The left sidebar is gone on every page, and the main content uses the full
  width.
- The logo sits at the far left of the header row on every page, and clicking
  it navigates to the Overview.
- A Change button beside the project name opens a dropdown panel listing every
  project the viewer can see, sorted by name. The current project is marked.
- Picking a project in the panel navigates to that project's Dashboard and
  closes the panel.
- The panel closes on Escape, on a click outside it, and after a choice. It is
  keyboard reachable: Tab to the button, then Enter or Space to open it, and
  arrow keys move through the projects.
- The button carries `aria-haspopup` and `aria-expanded`, which reflects
  whether the panel is open.
- For admins the panel ends with "+ Add project", which opens the existing
  create modal. Non-admins do not see that entry.
- A project created from the panel appears in the panel's list without a
  reload.
- The user's name and a Log out button sit on the right of the header row, and
  Log out still signs the user out.
- On the Overview the header row shows the logo, the Change button, and the
  user's name with Log out, but no project name, status or role.
- The panel is custom-styled with the shared CSS primitives (`.card` surface,
  `.btn`); it is not a native `<select>` or browser default.
- At phone width the header row wraps cleanly and does not cause horizontal
  page scroll. The panel stays within the viewport.
