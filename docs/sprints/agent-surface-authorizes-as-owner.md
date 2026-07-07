---
sprint: Agent Surface Authorizes as the Owner
stories:
  - 25-agent-tokens-bounded-by-owner-reach
status: done
created: 2026-07-08
---

## Goal

The agent controllers run **no** authorization today — they trust the token's
ability strings, so an agent can act beyond its owner's role and keeps working
after the owner's role changes. This sprint makes every agent request obey the
owner's **live** role, via the same role-based policies the human surface uses,
so an agent can never exceed its owner and role changes propagate with no
reissue. The token format is left untouched this sprint: the existing
fine-grained abilities remain as an extra gate (strictly safer), and are removed
in the follow-up sprint once the owner's role is the source of truth.

## Acceptance Criteria

- [ ] **Reads require owner membership.** An agent read of a project succeeds only
  if the token's owner has a live role on it (owner `view` policy); otherwise
  404, matching the human read-scoping convention. (This inverts the current
  agent tests, which deliberately give the owner no membership.)
- [ ] **Writes require the owner's role to permit them.** Agent create/update/
  delete is judged by the same `UserStory`/`Sprint`/`Submission` policies as the
  human surface, with the token owner as the actor: a developer-owned token
  cannot author the backlog, a stakeholder-owned token is read-only. Forbidden
  actions return 403.
- [ ] **Role revocation neuters live tokens.** Removing the owner's role on a
  project stops their existing token acting there (403/404), with no reissue.
- [ ] **Role downgrade narrows immediately.** Demoting the owner (e.g.
  product-owner → stakeholder) drops their token to the new role's permissions on
  the next request.
- [ ] **Within-role behaviour still works.** A product-owner-owned token retains
  the full CRUD it had before (regression guard).
- [ ] **Human-only actions stay off the agent surface.** A test pins that no agent
  route exists for sprint approval (or any human-only action).
- [ ] `php artisan test` is green.

## Tasks

- [ ] Write tests (red) that owner-role governs agent requests: owner-with-role
  succeeds; owner-without-role and role-revoked → 404/403; role-downgrade narrows;
  product-owner agent full CRUD; stakeholder agent read-only.
- [ ] Rewrite the existing agent controller tests so the token owner is attached
  to the project with the intended role (they currently attach no membership and
  assert the opposite, old model).
- [ ] Add owner-role authorization to `Api/Agent/UserStoryController`,
  `SprintController`, and `SubmissionController`: guard project visibility via the
  owner `view` policy (404 for non-members) and `authorize()` each write against
  the same policy the human controller uses, with `$request->user()` as the actor.
- [ ] Add a test asserting no agent route exists for human-only actions
  (sprint approve).
- [ ] Run `php artisan test`.

## Risks and Open Questions

- **Status-code convention.** Use 404 for an owner-unreachable project (parity
  with the human read-scoping stance) and 403 for an in-project action the owner's
  role forbids. Confirm during execution and keep consistent across resources.
- **Agent-only broader verbs.** The agent surface exposes verbs the human surface
  lacks (submission hard-delete, triage-via-update, sprint delete). Decide which
  owner role each requires — the human policies have no equivalent method, so new
  policy methods may be needed. An agent must never exceed its owner here either.
- **Token format unchanged this sprint.** The fine-grained abilities still gate in
  parallel (harmless overlap); they are removed in the follow-up sprint
  (`agent-token-project-scope`) once owner-role enforcement is the source of truth.
