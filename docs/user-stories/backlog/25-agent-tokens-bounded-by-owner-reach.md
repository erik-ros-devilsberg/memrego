---
story: Agent Tokens Bounded by Their Owner's Reach
created: 2026-07-07
---

## Description

An agent is a scoped token that acts *as* the human who issued it. Today that
principle is not actually enforced: `agent:token` (`IssueAgentToken`) will mint
**any** ability for **any** user found by email, with no check on who is asking
or on whether the issuer can reach the project named in the ability. The agent
API then authorizes purely on the token ability and never consults the issuing
human's project roles. Net effect: a token can grant access its owner does not
have — e.g. a `project:2:stories:write` token minted for someone with no role
on project 2, who can then rewrite project 2's backlog through the agent
surface. That breaks the whole "an agent is you, bounded" model.

Fix it to the intended rules:

- **Any authenticated user may create agent tokens** — admin, product-owner,
  developer, or stakeholder alike. There is no privileged minting role; safety
  comes entirely from the reach bound below, not from restricting who may ask.
- **A token's reach may not exceed the issuer's own reach, bounded at the
  project level.** An issuer can only extend privileges they themselves hold. A
  token may name only projects the issuer has a role on: if developer *dev1* has
  access to project 1 but not project 2, a token *dev1* issues can carry
  `project:1:*` abilities but **cannot** carry any `project:2:*` ability.
- **Within a reachable project, the owner's standard role permissions apply.**
  The token scopes *which projects and resources* the agent touches; what it may
  actually do there is governed by the issuer's standard role — the same policies
  a human owner faces. A stakeholder's agent is read-only; a developer's agent
  can update sprints but not author the backlog; a product-owner's agent carries
  the owner's full write reach. The agent is never more privileged than its
  owner.

The agent's effective access is therefore the **intersection** of the token's
abilities and the owner's current reach in the system — so an ability naming a
project (or an action) the owner cannot reach is refused, and if the owner later
loses that reach the token loses it too.

This is a security-model correction: it involves real code changes to token
issuance and agent-request authorization, and lands with tests (TDD).

## Acceptance Criteria

- **Any authenticated user may mint.** Issuing an agent token is open to every
  role — there is no minting-privilege gate. Safety is enforced by the reach
  bound, not by who is allowed to ask.
- **Abilities cannot exceed the issuer's project reach.** Token issuance rejects
  any ability that names a project the issuer has no role on. A developer with
  access to project 1 only cannot mint a token bearing a `project:2:*` ability;
  the attempt fails with a clear error and no token is created. Admins are
  unbounded (they reach every project). The bound is at the project level — the
  token does not encode finer per-action grants.
- **The agent surface honours the owner's current reach and role, not just the
  token.** Agent-authenticated requests are authorized against the intersection
  of the token abilities **and** the issuing human's live reach: the project must
  still be one the owner reaches, *and* the action is subject to the owner's
  standard role permissions (the same policies a human owner faces). An agent can
  never do what its owner's role could not — a developer's `stories:write` token
  still cannot author the backlog. If the owner's role on a project is removed
  after the token was minted, that token can no longer act on the project.
- **Wildcard is bounded by owner.** A `*` token issued by an admin reaches every
  project (unchanged). A `*` (or broad) token in the hands of a non-admin owner
  is bounded to the projects that owner actually reaches — `*` never means "all
  projects" for someone who isn't an admin. The exact representation is a shaping
  detail, but the reach must not exceed the owner.
- **`agent:token` (`IssueAgentToken`) enforces the above** and reports refusals
  clearly (unknown issuer authority, project out of reach). The command signature
  gains whatever it needs to identify the issuing actor.
- Behaviour is covered by tests, written first: the accepted cases (admin mints
  anything; developer mints within reach; agent acts within owner reach) and the
  refused cases (non-dev/non-admin mints; developer mints out-of-reach ability;
  agent request blocked once owner loses the role). `php artisan test` is green.
- `docs/agent-api.md` (and any auth docs) state the bounded-reach and
  who-may-mint rules explicitly.

## Notes / Open Questions (resolve during shaping)

- **Granularity — resolved: project-level token bound + standard role
  permissions.** The token's reach is bounded only at the **project** level; it
  does not encode fine-grained per-action grants. Action-level limits come for
  free by applying the issuer's *standard role permissions* at request time — a
  developer-issued `stories:write` token still cannot create stories, because the
  developer role cannot. Keep the coarse token ability model; enforce the fine
  limits through the owner's role/policies.
- **Who may mint — resolved: everyone.** Reconsidered from the earlier
  admin/developer-only idea: any authenticated user may mint an agent token,
  because the reach bound already guarantees an agent can never exceed its owner.
  A stakeholder's agent is simply a read-only agent on the stakeholder's own
  projects.
- **Enforcement point.** Mint-time rejection is the minimum; request-time
  intersection is what makes role revocation actually neuter live tokens. Decide
  whether to do both (recommended) or defer request-time to a follow-up.
- **Existing tokens.** Any tokens already issued outside these rules: revoke and
  reissue, or grandfather? DB/token changes are Erik's to run (POC-acceptable to
  wipe).
- **Relationship to stories 23/24.** Story 23 unit-tests policy decision logic;
  story 24 tests the access-control seams end-to-end. This story defines and
  enforces the agent-reach *rule* those tests then lock down — 24's "item 1" is
  resolved here.
