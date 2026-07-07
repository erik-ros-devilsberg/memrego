---
story: Agent Token Model and Dedicated API Surface
created: 2026-07-07
---

> **Progress: Part 1 done; Part 2 in progress (1 of 2 sprints shipped).**
> - **Part 1** (retire the agent-account model; agents become scoped tokens
>   issued to humans; approve gated by auth mechanism) shipped in the
>   `agent-token-model` sprint (2026-07-07, done — see `docs/system.md`).
> - **Part 2, sprint 1** — the dedicated `/api/agent/*` surface, strict
>   token-vs-session separation (admin-agent-as-Erik retired), and full-CRUD
>   agent **user stories** — shipped in the `agent-api-surface-and-auth-separation`
>   sprint (2026-07-07, done — see `docs/system.md`).
> - **Remaining:** Part 2, sprint 2 — full-CRUD agent **submissions** (incl.
>   triage + delete) and **sprints** (agent-cannot-approve), plus the
>   `docs/agent-api.md` contract. Shaped in
>   `docs/sprints/agent-api-submissions-and-sprints.md`. Kept in the backlog
>   until that lands.

## Description

Agents are currently modeled as human-like accounts: a `users` row with
`is_agent=true`, a unique **email** as identifier, and a nullable password.
`make:agent <email>` creates them; `agent:token <email>` issues tokens by email
lookup. This conflates machine clients with humans and causes real friction —
e.g. the password-reset flow (story 18) has to special-case agent emails so a
human can't request a reset link for one. It also means agent traffic rides on
the **same API endpoints humans use**.

Agents are not people. An agent is a token — minted by a human owner, dropped
into the agent repo's local config file — that grants scoped, machine-only
access. This story removes the agent-as-account model and gives agents their
own dedicated, separated API surface, distinct from the endpoints the human
dashboard uses.

This is a rework of the shipped "Agent API Auth with Sanctum" design, not a
greenfield feature. It unblocks a clean version of story 18 (the agent-safety
clause disappears once agents have no email).

## Acceptance Criteria

- Agents no longer have an **email address or login identity** for
  authentication. The `is_agent` user flag and `make:agent` command are removed
  (or repurposed away from creating email-bearing user rows).
- A **human owner issues a scoped token** for an agent; that token is the
  agent's only credential and is intended to live in the agent repo's local
  config file. Token abilities continue to scope access per
  project/resource/action.
- Agents call a **separate set of endpoints**, distinct from the human/dashboard
  API (e.g. an `/api/agent/*` surface behind its own middleware group). Agent
  and human API concerns are cleanly separated.
- The **v1 agent endpoint surface** covers exactly three resource groups, each
  exposing **full CRUD** (list/read, create, update, delete) and each gated by
  its own scoped token abilities:
  - **Submissions** — the submission intake (story 16, the `Submission` model /
    `/projects/{slug}/submissions`). Abilities
    `project:<slug>:submissions:{read,write}`.
  - **User stories** — the project backlog. Abilities
    `project:<slug>:stories:{read,write}`.
  - **Sprints** — sprint plans, progress, and completion. Abilities
    `project:<slug>:sprints:{read,write}`.
  A token only reaches the endpoints its abilities name — the abilities are what
  limit the scope of an agent's access. Full CRUD on a resource requires the
  `:write` ability; read-only tokens get only list/read.
- **Approval remains human-only.** Even a token with full CRUD on sprints cannot
  move a sprint to `approved` — that gate is reserved for a human at the
  dashboard (reworked off `is_agent` to the token-auth model, per below).
- An **agent token cannot reach human/session/dashboard endpoints**, and the
  human SPA does not authenticate against the agent endpoints.
- Authorization for agents is driven by **token abilities**, not an `is_agent`
  user flag. Any logic currently keyed on `is_agent` (e.g. the
  `SprintPolicy` "agents cannot approve" gate) is reworked to the new model.
- `whoami` (or its agent equivalent), the seeders, and all affected tests are
  updated; no `is_agent`/agent-email references remain where the model was
  removed. The suite is green.
- After this change, **story 18 can drop its agent-safety clause** — there are
  no agent emails for the password-reset flow to leak.

## Notes / Open Questions (resolve during shaping)

- **Token ownership.** "Created by their human" implies the token is owned by
  the issuing human user, scoped down by abilities. Alternative: keep a
  lightweight non-human **agent record** (name, owner, project — *no* email, no
  login) purely to label/audit tokens without reintroducing human-like
  accounts. Decide which.
- **Route shape.** Confirm the separated surface: `/api/agent/*` prefix + a
  dedicated middleware group, versus tagging existing routes. What guard chain
  do the agent routes use?
- **v1 endpoint set.** *Resolved:* three resource groups — **submissions**,
  **user stories**, **sprints** — each with **full CRUD** (see Acceptance
  Criteria); approval stays human-only. Each gated by its own
  token ability; a token reaches only the endpoints its abilities name. Exact
  per-endpoint verbs/paths (which map largely onto story 13) to be pinned during
  shaping.
- **Migration/back-compat.** Existing agent user rows + issued tokens: migrate,
  or wipe-and-reissue (POC-acceptable)? DB changes are Erik's to run.
