---
sprint: Agent API Submissions and Sprints
stories:
  - 22-agent-token-model-and-api
status: planned
created: 2026-07-07
---

## Goal

Completes the v1 agent surface started in the Agent API Surface and Auth
Separation sprint by adding the remaining two resource groups — submissions and
sprints — each with full CRUD, and ships `docs/agent-api.md`, the contract
DevilsbergOS integrates against. Approval stays a human-only act throughout.

## Acceptance Criteria

- [ ] `/api/agent/projects/{slug}/submissions` exposes **true full CRUD** —
      `index`, `show`, `store`, `update`, `destroy` — gated by
      `ability:project:submissions:read` (index/show) and
      `ability:project:submissions:write` (store/update/destroy). This exceeds
      the capture-only human surface: agents can **triage** (change status,
      e.g. promote/decline) via `update` and **hard-delete** via `destroy`.
- [ ] The agent submissions `index` is **blanket project-wide** (the whole
      intake queue), not filtered to the owning human; `store` stamps the owning
      human as `user_id`.
- [ ] `/api/agent/projects/{slug}/sprints` exposes **full CRUD** — `index`,
      `show`, `store`, `update`, `destroy` — gated by
      `ability:project:sprints:read` (index/show) and
      `ability:project:sprints:write` (store/update/destroy). `store`/`update`
      reuse the human surface's story-sync and cascading story-status behavior.
- [ ] **Approval remains human-only.** The agent sprint surface exposes **no
      approve route**, and an agent `update` that sets `status` to `approved`
      is rejected (so the approval cascade cannot be triggered via a token).
      Other status transitions remain free.
- [ ] All agent endpoints honor token abilities only (no membership policy),
      return 403 on missing ability and on cross-project access, and carry lean
      payloads (no dashboard `can` blocks).
- [ ] `docs/agent-api.md` documents the complete agent contract: base path,
      bearer-token auth, the ability name required per endpoint, and a minimal
      example request + response for every endpoint across submissions, stories
      (from the prior sprint), and sprints.

## Tasks

- Write tests for agent submissions CRUD including `destroy` and status triage,
  blanket project-wide index, and ability/cross-project denials.
- Write tests for agent sprints CRUD and the agent-cannot-approve guard: no
  approve route exists, and `update` to `status=approved` is rejected.
- Implement `App\Http\Controllers\Api\Agent\SubmissionController` — full CRUD,
  blanket queue, triage via update, hard delete; lean payloads.
- Implement `App\Http\Controllers\Api\Agent\SprintController` — full CRUD, no
  approve, reject `status=approved` on update, reuse story-sync + status cascade.
- Register the submissions and sprints routes in the `/api/agent` group with
  their `ability:` middleware.
- Write `docs/agent-api.md` — the endpoint set, ability names, and per-endpoint
  request/response examples for all three resource groups.

## Risks and Open Questions

- **`status=approved` back door.** The human sprint `update` cascades on status
  including `approved`; the agent path must explicitly reject that value or an
  agent could approve by side effect. Cover with a dedicated test.
- **Agent submission powers exceed the dashboard.** Destroy + triage on the
  agent surface are intentionally broader than the capture-only human UI
  (confirmed). Note this asymmetry in `docs/agent-api.md` so it's not read as a
  bug.
- **Overlap with backlog story 13 (Agent API endpoints).** Story 13 predates
  the token rework and describes an overlapping (but auth-outdated) endpoint set.
  On wrap, reconcile: fold 13 into this contract or retire it to avoid a second
  competing spec.
