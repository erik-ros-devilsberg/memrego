---
story: Agent Tokens Authorize as the Owner, Scoped by Project
created: 2026-07-07
---

## Description

An agent is not an account, and its token is not a privilege grant. The token is
**authentication** — it says "this request is `<human>`'s agent" — plus a
**project scope** the issuing human chooses from their own memberships.
Authorization is then the human's own, evaluated **live** and **role-based**, on
every request.

Today the design is inverted. The token carries fine-grained
`project:<slug>:<resource>:<action>` abilities that act as standalone grants; the
`ability:` middleware (`EnsureTokenAbility`) authorizes purely on those strings;
and the agent controllers never consult the owner's role at all. That lets a
token outlive or exceed its owner's authorization — a `project:2:stories:write`
token keeps working even for someone with no role on project 2, or after they
lose it. Replace that with the intended model.

**The model:**

- **Token = authn + project scope.** When issuing a token the human selects one
  or more of the projects *they* are a member of (they may select all of their
  own). The token stores that project set — nothing finer. It can never include a
  project the issuer is not a member of.
- **Authorization is the owner's live role.** On an in-scope project the agent
  has exactly the owner's *current* role there, judged by the same role-based
  policies the human dashboard uses. The token confers no permission of its own;
  it only says which projects the agent may act within. Change the owner's role
  and the agent changes; remove the membership and the agent loses that project.
  There is no wildcard ability — "all projects" means the explicit set the issuer
  selected, never a system-wide `*`.
- **Agent-permissible actions only exist on the agent endpoints.** Anything a
  human may do but an agent may not — e.g. approving a sprint — simply has no
  agent route. The agent-vs-human line is drawn by *which endpoints exist*, not
  by a per-action check inside a shared surface.

Effective agent access = **(the token's project scope) ∩ (the owner's live role
on each project)**, reachable only through the endpoints the agent surface
exposes.

This story replaces the earlier split into "mint-time bound" (old 25) and
"request-time enforcement" (old 26) — those were two halves of a scoped-ability
model that no longer applies. It resolves story 24's "item 1" and is the
prerequisite for story 24's agent-surface seam tests.

## Acceptance Criteria

- **Token scope is a subset of the issuer's projects.** Issuance lets the human
  select from the projects they are a member of; a project they hold no role on
  cannot be selected (rejected with a clear error). Selecting "all" yields
  exactly the set of projects the issuer currently belongs to.
- **No fine-grained or wildcard abilities.** Tokens no longer carry
  `resource:action` abilities, and `*` is rejected. The scope is project-level
  only; the role is never encoded on the token.
- **The agent surface authorizes via the owner's live role.** An agent request to
  an in-scope project is allowed or denied exactly as the owner's *current* role
  would be, judged by the same policies the human surface uses. A request to a
  project outside the token's scope is refused even when the owner is a member.
- **Role changes propagate with no reissue.** Downgrading the owner's role on a
  project narrows the agent immediately; removing the membership removes that
  project from the agent — both without touching the token.
- **Human-only actions have no agent endpoint.** There is no agent route for an
  action reserved to humans (sprint approval); the agent surface exposes only
  agent-permissible actions.
- **`agent:token` reflects the model** — it selects projects (a subset of the
  issuer's memberships), stores a project scope, rejects out-of-membership
  projects and wildcards, and no longer accepts resource/action abilities.
- Behaviour is covered by tests, written first: accepted cases (issue within the
  owner's projects; agent acts within the owner's live role) and refused cases
  (select a project the issuer doesn't belong to; `*`; agent request to an
  out-of-scope project; agent action the owner's role forbids; agent action after
  the owner's role is revoked). `php artisan test` is green.
- `docs/agent-api.md` states the model: token = authn + project scope, authz =
  owner's live role, only agent-permissible actions exist on the surface.

## Notes / Open Questions (resolve during shaping)

- **Granularity is the project-role pair.** A token cannot carry a partial role,
  nor any reach beyond the issuer's own memberships. Selecting a project implies
  the issuer's live role on it.
- **Issuer = the human whose agent it is.** On the CLI they are named by email
  and the selectable projects are that human's memberships. A future dashboard
  self-service flow would let a logged-in human select among their own projects.
- **Existing tokens/abilities** minted under the old ability model are
  wiped/reissued — Erik runs it, POC-acceptable.
- **Sizing — likely two sprints:** (a) issuance + project-scope storage +
  `agent:token` rework; (b) the agent surface authorizing via the owner's live
  role — rip out `EnsureTokenAbility`, add the owner-role policy checks the agent
  controllers currently lack. Decide the split at shape time.
- **Relationship to story 24.** Story 24's agent-surface seam tests lock this
  model end-to-end and depend on it landing first.
