---
story: Unit-Test the Domain Layer Beyond the Happy Path
created: 2026-07-07
---

## Description

The suite today is almost entirely **feature/HTTP tests** — `tests/Unit/`
holds nothing but a `.gitkeep`. That means the hub's domain rules (status
enums, transition guards, token-ability parsing, policy decisions, model
casts and relationships) are only ever exercised *indirectly*, through a
full request round-trip, and only along the paths the HTTP tests happen to
walk. The failure modes that actually bite — an illegal status transition, a
malformed or over-broad token ability, a policy that silently returns the
wrong answer for a null or cross-project subject — are exactly the ones a
request-level test tends to skip.

Add a real unit layer that tests these rules in isolation, at their source,
and **deliberately push past the happy path**: invalid input, boundary
values, nulls, empty collections, wrong project/owner, and every branch of
each guard. Unit tests here are cheap, fast, and pin the behaviour precisely
where it lives, so a future refactor that breaks a transition rule fails one
tight test instead of a dozen noisy feature tests (or, worse, none).

This is a testing/quality story: no product behaviour changes. If a unit
test surfaces a genuine domain bug, that bug is either fixed under this story
or captured as a new backlog story — it is not papered over by asserting the
buggy behaviour.

## Acceptance Criteria

- A populated `tests/Unit/` suite covers the domain layer directly (no HTTP
  round-trip, minimal or no DB where the logic is pure), organised to mirror
  `app/` (e.g. `tests/Unit/Models/`, `tests/Unit/Enums/`,
  `tests/Unit/Policies/`). The `.gitkeep` placeholder is removed.
- **Status enums and transition guards** are exhaustively tested:
  `SprintStatus`, `SubmissionStatus`, `SubmissionType`, `UserStoryStatus`.
  For every enum, assert the full set of allowed values/labels and that any
  `from()`/`tryFrom()` or transition helper **rejects** unknown, empty, and
  wrong-case input. For each state machine, test both **every legal
  transition and a representative set of illegal ones** (e.g. approving an
  already-cancelled sprint, moving a story to a status it can't reach) rather
  than only the one happy transition.
- **Token-ability parsing / matching** (the `project:<slug>:<resource>:<action>`
  scheme) is unit-tested against adversarial input: malformed strings,
  missing segments, unknown resource or action, wrong slug, `read` vs `write`
  scoping, wildcard/over-broad grants if any exist, and case sensitivity. A
  read-only ability must **not** satisfy a write check.
- **Policies** (`ProjectPolicy`, `SprintPolicy`, `SubmissionPolicy`,
  `UserStoryPolicy`) are tested at the unit level for their decision logic,
  including the negative and edge cases feature tests gloss over: a user with
  no role on the project, the wrong role, a subject belonging to a *different*
  project, a user holding *different roles on two projects* (the role on one
  must not decide access on the other), a null/soft-deleted subject, and the
  **human-only approval gate** (token-authenticated request cannot approve a
  sprint) driven off the token-ability model rather than any retired
  `is_agent` flag. This is the policy *decision logic in isolation* — the
  end-to-end wiring of these same rules through routes/middleware/controllers
  (cross-project writes, the agent authorization boundary, wildcard reach) is
  the sibling story `24-access-control-seam-tests`, not this one.
- **Model units** — casts, accessors/mutators, enum casting, relationships,
  scopes, and any `slug`/identifier generation — are tested, including
  boundary cases: empty/duplicate slug handling, null nullable fields, and
  that enum-cast columns reject invalid stored values.
- Tests are **behaviour-focused and independent**: each names the rule and
  the boundary it pins, no test depends on another's ordering, and factories
  (not hand-built fixtures) supply model state where a DB is needed.
- Coverage is meaningful, not cosmetic: the **negative/edge cases outnumber
  the happy-path cases** for each state machine and guard. Assertions check
  the specific outcome (the exact exception type/message, the exact rejected
  transition), not just "an error happened".
- `php artisan test` is green, the new unit tests run under the `Unit` suite
  (fast, isolated), and CI/the default `php artisan test` run includes them.
- Any real defect a unit test uncovers is fixed here or written up as a new
  backlog story — never encoded as an expected-but-wrong assertion.

## Notes / Open Questions (resolve during shaping)

- **Pure vs. DB-touching.** Prefer pure PHPUnit unit tests (no
  `RefreshDatabase`) for enums and ability parsing; reserve the DB for
  model/relationship/policy tests that genuinely need persisted state. Decide
  the split during shaping.
- **Scope boundary.** This story is the domain/model/policy layer *in
  isolation*. End-to-end access-control enforcement through the API surface
  (cross-project human writes, the role-agnostic agent authorization
  boundary, wildcard-token blast radius, scoped-binding leaks) lives in the
  sibling story `24-access-control-seam-tests` — keep those there. The Vue
  component suite (`npm run test:vue`) is also out of scope. Capture any other
  larger gaps as separate stories.
- **Existing duplication.** Some rules are already touched by feature tests
  (e.g. `SprintPolicyTest`, `SprintTest`). Where a unit test fully supersedes
  a feature assertion, note it — but do not delete feature tests under this
  story.
