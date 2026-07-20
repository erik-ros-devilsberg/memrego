---
sprint: Agent Tokens Pinia Store
stories:
  - 34-agent-tokens-pinia-store
status: in-progress
created: 2026-07-19
---

## Goal

A project's agent tokens are fetched into a local ref in `ProjectTokens.vue`, and
create/revoke patch only that local copy. This sprint gives tokens a per-project
Pinia store following the story-29 pattern, so the token list is one source of
truth — while preserving the one-time-plaintext reveal that must never be
persisted.

## Acceptance Criteria

- [x] A `tokens` Pinia store keyed by project slug, following the story-29
      conventions.
- [x] Actions cover `load` (cached per slug), `create`, and `revoke`; each
      mutates store state so the list reflects changes without a reload.
- [x] `ProjectTokens.vue` reads/writes through the store, not direct API calls
      (`/api/projects/{slug}/tokens[/{id}]`).
- [x] On create, the one-time plaintext is revealed exactly once on the creating
      client (component-local `reveals` map) and is **not** retained in store
      state — the store strips `plain_text_token` and keeps only metadata.
- [x] The `can_create` meta and per-row `can.revoke` flag are preserved; the
      own-vs-all scoping is driven by what the API returns, not re-derived.
- [x] The revoke flow still routes through the shared `ConfirmDialog` before the
      store action fires.
- [x] Loading/error states are handled; existing behaviour is unchanged (the
      component spec passes as-is).
- [x] No backend change.

## Tasks

- [x] Write tests for the tokens store: `load` caches/de-dupes per slug, buckets
      independent, `create` appends the row and returns the plaintext without
      persisting it, `revoke` drops the row.
- [x] Confirm the `ProjectTokens` spec still holds via the store — the one-time
      reveal (now a component-local map) and confirm-before-revoke pass unchanged.
- [x] Implement `resources/dashboard/stores/tokens.js` keyed by slug, keeping the
      plaintext ephemeral (row metadata only in durable state).
- [x] Refactor `ProjectTokens.vue` onto the store.
- [x] Run `npm run test:vue` (all 109 pass) and `npm run build` (compiles).

## Risks and Open Questions

- Depends on story 29 (Pinia foundation and store conventions) — execute that
  sprint first.
- Never store the plaintext token durably — it is shown once, then only its
  metadata (name, description, owner, last-used) lives in the store.
