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

- **Only `admin` and `developer` actors may create agent tokens.** Other roles
  (product-owner, stakeholder) cannot mint tokens. Admins mint without limit;
  developers mint only within their own reach.
- **A token's abilities may not exceed the issuer's own reach.** An issuer can
  only extend privileges they themselves hold. If developer *dev1* has access to
  project 1 but not project 2, a token *dev1* issues can carry
  `project:1:*` abilities but **cannot** carry any `project:2:*` ability. The
  agent inherits a subset of its owner's access, never a superset.

The agent's effective access is therefore the **intersection** of the token's
abilities and the owner's current reach in the system — so an ability naming a
project (or an action) the owner cannot reach is refused, and if the owner later
loses that reach the token loses it too.

This is a security-model correction: it involves real code changes to token
issuance and agent-request authorization, and lands with tests (TDD).

## Acceptance Criteria

- **Minting is authorized.** Issuing an agent token is a privileged action that
  only `admin` and `developer` actors may perform. A product-owner or
  stakeholder attempting to mint a token is refused. (Applies wherever tokens can
  be minted — the `agent:token` CLI now, and any future dashboard/self-service
  surface.)
- **Abilities cannot exceed the issuer's reach.** Token issuance rejects any
  ability that names a project the issuer has no role on. A developer with
  access to project 1 only cannot mint a token bearing a `project:2:*` ability;
  the attempt fails with a clear error and no token is created. Admins are
  unbounded (they reach every project).
- **The agent surface honours the owner's current reach, not just the token.**
  Agent-authenticated requests are authorized against the intersection of the
  token abilities **and** the issuing human's live project reach — not the token
  ability alone. If the owner's role on a project is removed after the token was
  minted, that token can no longer act on the project. (Defense in depth: even a
  stale or over-broad ability grants nothing the owner can't currently do.)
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

- **Resource/action granularity vs. role.** Agent abilities are coarse
  (`<resource>:read|write`) while human policies are finer (view/create/update/
  delete, product-owner vs developer). A developer can update a sprint but cannot
  *create* stories or sprints. Decide whether "within the issuer's reach" is
  bounded only at the **project** level (issuer has any role there) or also at the
  **action** level (a developer-issued `stories:write` token can't create stories
  the developer couldn't create). Project-level is the floor; action-level is the
  stricter, more correct reading of "limited to their own reach."
- **Why exclude product-owner from minting?** Confirm this is intended — the
  product-owner has the *most* write reach (owns backlog and sprints), so
  excluding them from issuing agents is a deliberate choice worth recording.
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
