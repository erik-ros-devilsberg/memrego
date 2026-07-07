---
story: Close the Access-Control Test Gaps at the Seams
created: 2026-07-07
---

## Description

An audit of the current suite found the two main access axes are well
covered on their own — human/session per-project + per-role, and agent/token
per-project + per-action — plus the strict session-vs-token separation. The
holes are all at the **seams between those axes**, exactly where a real
authorization regression would slip through unnoticed because no single test
walks that path.

Concretely, the audit surfaced these untested boundaries:

1. **The agent surface never consults the issuing human's project role.**
   `Api/Agent/*Controller` authorizes purely on the token ability, and
   `agent:token` will mint *any* ability for *any* user with no reach check, so
   a token can grant access its owner does not have. **Resolved: this is a
   defect, not a design choice.** The intended rule — only admin/developer may
   mint, and a token's reach may not exceed the issuer's own reach — plus its
   enforcement lives in the sibling story `25-agent-tokens-bounded-by-owner-reach`.
   The seam *tests* for it can be folded into story 25 (which is TDD) rather than
   duplicated here; this story keeps items 2–5.
2. **Cross-project writes for humans are untested.** Every write test uses a
   member of the *same* project. There is no case for "product-owner of
   project A is denied creating/updating/deleting a story or sprint on project
   B." Read-scoping (404) is covered; the write path relies on the same
   `membership()` query but is never exercised.
3. **Role does not leak across projects.** No test has one user hold
   *different* roles on two projects (e.g. product-owner on A, stakeholder on
   B) and confirms a write to B is judged by B's role, not A's.
4. **Wildcard `*` token blast radius is undocumented by test.** A `*` token
   bypasses the ability middleware entirely, so one wildcard agent token acts
   on *all* projects and resources. Tests confirm it passes on the tested
   project but never assert the scope. Pin the intended reach.
5. **Cross-project resource access with a matching-slug token is untested.**
   Scoped route bindings should 404 a sprint/story/submission id that is not
   under the URL's project, even with a valid ability for that project. Framework
   -level and low risk, but it is the actual data-layer enforcement and nothing
   asserts it.

This is a testing/security-hardening story. Where a test uncovers a genuine
authorization defect, it is fixed here or written up as a new story — never
asserted as expected-but-wrong behaviour. Item 1 in particular may produce a
small code change (a guard in `agent:token`) once its intent is decided.

## Acceptance Criteria

- **Agent authorization boundary (item 1) is owned by story 25.** The
  role-agnostic agent surface is a defect; its fix and tests live in
  `25-agent-tokens-bounded-by-owner-reach`. No item-1 work is duplicated here.
- **Cross-project human writes (item 2) are denied and tested.** For stories,
  sprints, and submissions: a product-owner of project A attempting a
  create/update/delete on project B receives the correct rejection (403/404 to
  match the existing read-scoping convention), for every write verb the human
  surface exposes.
- **Role isolation across projects (item 3) is tested.** A user who is
  product-owner on project A but only a stakeholder (or non-member) on project
  B is held to B's role when acting on B — the A role must not grant B write
  access.
- **Wildcard token reach (item 4) is asserted.** A test documents the intended
  blast radius of a `*` token across *multiple distinct projects* and all three
  agent resource groups, so the scope is a locked contract rather than an
  accident of the middleware.
- **Cross-project resource binding (item 5) is tested.** A token validly scoped
  to project A, using an ability that matches the URL, cannot reach a
  sprint/story/submission id that belongs to project B (scoped binding → 404),
  on both the agent and human surfaces where nested bindings apply.
- Tests live alongside the existing feature/integration suites
  (`tests/Feature/Api/**`), name the seam they pin, and use factories for
  multi-project / multi-role setup. Each is independent of test ordering.
- Any real authorization defect surfaced is fixed under this story or filed as
  a new backlog story; none is encoded as an expected assertion of buggy
  behaviour.
- `php artisan test` is green with the new cases included.

## Notes / Open Questions (resolve during shaping)

- **Item 1 is a design decision, not just a test.** Loop in whether the
  role-agnostic agent surface is a deliberate "trust the minting step" model or
  an oversight. The answer changes whether this story ships a code change.
- **403 vs 404 convention.** The human read path returns 404 for a
  non-attached project (avoids leaking existence). Confirm the intended status
  for a *write* to a non-member project and keep it consistent across resources.
- **Relationship to story 23.** Story 23 unit-tests policy *decision logic* in
  isolation (including a cross-project subject). This story tests the same rules
  as they are enforced **end-to-end through the routes/middleware/controllers**.
  The two are complementary, not duplicative — 23 proves the rule is correct, 24
  proves the rule is actually wired into every endpoint.
