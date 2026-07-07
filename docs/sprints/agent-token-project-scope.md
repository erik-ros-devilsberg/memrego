---
sprint: Collapse Agent Tokens to a Project Scope
stories:
  - 25-agent-tokens-bounded-by-owner-reach
status: planned
created: 2026-07-08
depends_on:
  - agent-surface-authorizes-as-owner
---

## Goal

With the owner's live role now doing the real authorization (previous sprint),
the fine-grained `project:<slug>:<resource>:<action>` token abilities are
redundant. This sprint collapses the token to pure authentication plus a
**project scope**: `agent:token` lets a human select a subset of their own
projects, the token stores one `project:<slug>` per selection, and the ability
middleware becomes a simple project-scope check. The old ability model and its
dead code are removed. Effective access becomes exactly *(token's project scope)
∩ (owner's live role)*.

## Acceptance Criteria

- [ ] **Issuance selects the issuer's own projects.** `agent:token` takes
  `--project` (repeatable) naming project slugs; each must be one the issuer (the
  `email` user) is a member of. An out-of-membership project is rejected, no token
  is created, and the error names it. A convenience for "all my projects" scopes
  to exactly the issuer's current memberships.
- [ ] **No abilities, no wildcard.** `agent:token` no longer accepts `--ability`,
  rejects `*`, and requires at least one project. The token stores its scope as
  `project:<slug>` abilities (one per selected project) — no resource/action
  strings.
- [ ] **The surface enforces scope ∩ role.** An agent request is allowed only when
  the target project is in the token's scope **and** the owner's live role permits
  it (the policies from the previous sprint). A request to a project outside the
  token's scope is refused (403) even when the owner is a member.
- [ ] **Ability middleware simplified.** `EnsureTokenAbility` is reduced to a
  project-scope check (or replaced); the resource:action matching and wildcard
  handling are removed, and its unit test is updated.
- [ ] **Docs updated.** `docs/agent-api.md` states the model: token = authn +
  project scope, authz = owner's live role, only agent-permissible actions exist.
- [ ] `php artisan test` is green.

## Tasks

- [ ] Write tests (red) for `agent:token` project selection: within-membership
  success, out-of-membership rejection, empty/`*` rejection, "all" resolves to the
  issuer's memberships, stored scope is `project:<slug>`.
- [ ] Write tests for the surface: out-of-scope project refused even with owner
  membership; in-scope + permitted owner role → allowed.
- [ ] Rework `IssueAgentToken`: `--project` selection, validate against the
  owner's memberships (handle the admin edge case), store `project:<slug>` scope,
  drop `--ability`, the wildcard, and the `['*']` default.
- [ ] Simplify `EnsureTokenAbility` to a project-scope check; remove the
  resource:action and wildcard logic; update its unit test.
- [ ] Update the agent controller test token helpers to mint `project:<slug>`
  scope tokens.
- [ ] Update `docs/agent-api.md`.
- [ ] Run `php artisan test`.

## Risks and Open Questions

- **Admin issuer edge case.** Admins reach every project but may hold no pivot
  rows. Decide whether an admin may scope a token to any project (recommended) or
  only to projects they have an explicit pivot membership on.
- **"All my projects" representation.** Prefer capturing an explicit enumeration
  of the issuer's *current* memberships at issue time (keeps "no wildcard"
  literal). Note the consequence: the token will not auto-include projects the
  owner joins later — that needs a new token.
- **Depends on `agent-surface-authorizes-as-owner`.** Collapsing the abilities
  before owner-role enforcement exists would remove action-level protection, so
  this sprint must run second.
