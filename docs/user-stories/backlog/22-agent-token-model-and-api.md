---
story: Agent Token Model and Dedicated API Surface
created: 2026-07-07
---

> **Progress: Part 1 done, Part 2 remains.** The model rework (retire the
> agent-account model; agents become scoped tokens issued to humans; approve
> gated by auth mechanism) shipped in the `agent-token-model` sprint
> (2026-07-07, done — see `docs/system.md`). **Remaining for this story:** the
> dedicated `/api/agent/*` endpoint surface and route-level ability enforcement
> — i.e. the criteria about agents calling a *separate set of endpoints* and an
> agent token not reaching human/dashboard endpoints. Shape that as the next
> sprint. Kept in the backlog until that lands.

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
- **v1 endpoint set.** Which agent endpoints ship first — pull assigned
  stories, read/update a sprint's task checklist, report status back? Scope to
  what DevilsbergOS actually needs today.
- **Migration/back-compat.** Existing agent user rows + issued tokens: migrate,
  or wipe-and-reissue (POC-acceptable)? DB changes are Erik's to run.
