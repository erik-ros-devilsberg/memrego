---
story: Project settings modal (data, authorisation, agent tokens)
created: 2026-07-18
---

## Description

The project detail page currently exposes goals/priorities editing through the
header framing button (opens `GoalsModal`). Replace that with a settings modal
that covers the whole project, reached from a gear icon, and turn the header
readout into a read-only excerpt.

Scope for this story is the **internal-tool** model (no self-registration, no
invitations, no payment). A separate later epic handles the SaaS pivot
(public sign-up, invite flow, paid project creation). Access rules here follow
the existing policies: `is_admin` bypasses everything; per-project reach comes
from the `project_user` pivot role (`product-owner`, `developer`,
`stakeholder`).

### Header changes (`ProjectDetail.vue`)

- The `project-detail__framing` button no longer opens an editor. It becomes a
  **read-only excerpt** of goals + priorities (clamped as today; empty state
  keeps the header height stable).
- Next to the excerpt, add a **gear icon button** that opens the new project
  settings modal. `GoalsModal` is removed/absorbed into the modal.

### Add-project button (`App.vue` sidebar)

- A new **"Add project"** button in the **left sidebar, beneath the project
  list**. Visible to **admins only**.
- Opens the same project modal in create mode (project-data tab only; the
  authorisation and agent-token tabs are meaningless before the project
  exists). Backend already has `POST /api/projects`
  (`ProjectPolicy::create` = admin only).

### The modal — three tabs

**Tab 1 — Project data.** All editable project fields (name, description,
status, repo_url, goals, priorities, config). Editing requires
`ProjectPolicy::update` (product-owner or admin); everyone else with access
sees it read-only. This subsumes the old goals/priorities editor.

**Tab 2 — Human authorisation.** Manage the project's human members
(`project_user` pivot):

- Lists current members with their role.
- **admin** can grant/change/remove **any** role, including `product-owner`.
- **product-owner** can add/remove **developer** and **stakeholder** members on
  their own project, but **cannot** grant `product-owner` (no co-owner via this
  tab) and cannot manage other product-owners.
- Role label stays **`stakeholder`** in code, DB, and UI (no "client" rename).
- Requires a new membership API (no endpoint exists today).

**Tab 3 — Agent tokens.** Manage Sanctum personal access tokens for this
project. A token authenticates as the human who created it, bounded by that
human's live role (story 22/25 model). The tab is scoped to the current
project — a token created here is scoped to this project only
(`project:<slug>` ability).

- **Everyone with project membership** (product-owner, developer, stakeholder)
  can **create** a token.
- **Creation form includes a `description`** field explaining what the agent is
  for (new `description` column on `personal_access_tokens`), plus a name/label.
- The **creating human stays responsible** for the token.
- **Visibility & revoke:**
  - developer / stakeholder: see and revoke **only tokens they created**.
  - product-owner / admin: see their own **plus all other** tokens on the
    project, and can revoke **any** of them.
- The token list shows an **owner column** (which human each token belongs to),
  a description, created, and last-used.
- Requires a new token API (tokens are CLI-only today via `agent:token`).

## Acceptance Criteria

### Header & excerpt
- The header framing readout is read-only and no longer opens an editor.
- A gear icon button beside it opens the project settings modal.
- Goals/priorities are edited only inside the modal (Tab 1), not from the header.

### Add project
- Admins see an "Add project" button in the left sidebar under the project list;
  non-admins do not.
- Clicking it opens the modal in create mode showing only the project-data tab.
- A successful create adds the project and attaches a `product-owner` (the
  chosen owner) to it.

### Tab 1 — project data
- Product-owners and admins can edit every project field and save.
- Non-editing members see the fields read-only.
- Saving updates the header excerpt without a page reload.

### Tab 2 — authorisation
- Admin can add/change/remove any member including product-owner.
- Product-owner can add/remove developer and stakeholder members only; the UI
  offers no product-owner option to them and the API rejects it (403).
- A developer or stakeholder cannot open/act on this tab (read-only or hidden).
- Role is displayed and stored as `stakeholder` (no "client" label).

### Tab 3 — agent tokens
- Any member can create a token with a name and a required description; the
  plaintext token is shown once on creation.
- A created token is scoped to the current project (`project:<slug>`).
- Developer/stakeholder see and can revoke only their own tokens.
- Product-owner/admin see all project tokens with an owner column and can
  revoke any of them.
- Revoking a token immediately invalidates it for agent API calls.

### Backend
- Migration adds a `description` column to `personal_access_tokens`.
- New membership endpoints manage the `project_user` pivot, authorised by a
  policy matching the rules above (product-owner limited to developer/stakeholder,
  admin unrestricted).
- New token endpoints (index/store/destroy) scoped per project, authorised by
  the visibility/revoke rules above.
- Tests cover each role's reach on both new API surfaces (authenticated and
  unauthenticated), per the project's testing standards.

## Notes

- This is large — at shaping time it may split into vertical slices
  (data tab + gear/excerpt/add-project, authorisation tab, agent-token tab).
- `CLAUDE.md` still says public registration is disabled; that stays true for
  this story and changes only in the later SaaS pivot epic.
