---
sprint: Agent Tokens Tab
stories:
  - 28-project-settings-modal
status: planned
created: 2026-07-18
---

## Goal

Give the project settings modal its third tab: create and manage the Sanctum
agent tokens scoped to this project, from the dashboard rather than the
`agent:token` CLI. Every member can mint a token they stay responsible for;
owners and admins oversee and can revoke every token on the project.

## Acceptance Criteria

- [ ] A new `Agent tokens` tab lists tokens scoped to the current project
      (ability `project:<slug>`), showing owner (the human), name, description,
      created, and last used.
- [ ] Any project member (product-owner, developer, stakeholder) can create a
      token from the tab with a name and a required description.
- [ ] A created token is scoped to the current project only (`project:<slug>`),
      bounded by the creator's reach, and its plaintext value is shown once on
      creation and never again.
- [ ] A developer or stakeholder sees and can revoke only the tokens they created.
- [ ] A product-owner or admin sees their own tokens plus all other tokens on the
      project, each with its owner, and can revoke any of them.
- [ ] Revoking a token deletes it so subsequent agent API calls with it fail
      (401).
- [ ] The list and its scoping refresh after create/revoke without a page reload.

## Tasks

- Write a migration adding a nullable `description` column to
  `personal_access_tokens`; keep the CLI `agent:token` working (description
  optional there).
- Write tests for the token endpoints per actor: member creates a token (scoped
  to this project, description required); developer/stakeholder list+revoke own
  only; product-owner/admin list all project tokens and revoke any; a foreign
  token is invisible/unrevokable to a non-owner non-admin. Test authenticated and
  unauthenticated.
- Write a test that a revoked token is rejected on the `/api/agent` surface.
- Implement a token API nested under a project: index (scoped by actor reach via
  the `project:<slug>` ability match), store (creates a token for the acting user
  scoped to this project, persists description, returns plaintext once), and
  destroy (revoke, authorised by owner-or-manager rules).
- Implement authorisation mirroring the visibility/revoke matrix; reuse the
  existing token-ability matching helper for the `project:<slug>` scope filter.
- Implement the `Agent tokens` tab UI in `ProjectModal.vue`: token list with the
  owner column, a create form (name + required description), one-time plaintext
  reveal, and per-row revoke gated by `can` hints.
- Extend the Vitest suite for the create form validation (description required),
  the one-time reveal, and owner-scoped vs full visibility.

## Risks and Open Questions

- Listing "all tokens on the project" means scanning `personal_access_tokens`
  whose abilities contain `project:<slug>`. Abilities are stored as JSON text;
  confirm the query approach (filter in PHP after a tokenable/ability fetch, or a
  LIKE prefilter) and keep it correct over clever.
- Creating a token via the dashboard uses `createToken` on the acting user, so
  the token's reach equals that user's live role — no elevation. Verify a
  stakeholder-created token cannot exceed stakeholder reach on the agent surface.
- Decide token expiry: match current CLI behaviour (no expiry) unless the tab
  should offer one — default to no expiry to stay consistent with `agent:token`.
