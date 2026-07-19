---
sprint: Agent Tokens Pinia Store
stories:
  - 34-agent-tokens-pinia-store
status: planned
created: 2026-07-19
---

## Goal

A project's agent tokens are fetched into a local ref in `ProjectTokens.vue`, and
create/revoke patch only that local copy. This sprint gives tokens a per-project
Pinia store following the story-29 pattern, so the token list is one source of
truth — while preserving the one-time-plaintext reveal that must never be
persisted.

## Acceptance Criteria

- [ ] A `tokens` Pinia store keyed by project slug, following the story-29
      conventions.
- [ ] Actions cover `load` (cached per slug), `create`, and `revoke`; each
      mutates store state so the list reflects changes without a reload.
- [ ] `ProjectTokens.vue` reads/writes through the store, not direct API calls
      (`/api/projects/{slug}/tokens[/{id}]`).
- [ ] On create, the one-time plaintext is revealed exactly once on the creating
      client and is **not** retained in store state across a reload.
- [ ] The `can_create` meta and per-row `can.revoke` flag are preserved; the
      own-vs-all scoping is driven by what the API returns, not re-derived.
- [ ] The revoke flow still routes through the shared `ConfirmDialog` before the
      store action fires.
- [ ] Loading/error states are handled; existing behaviour is unchanged.
- [ ] No backend change.

## Tasks

- [ ] Write tests for the tokens store: `load` caches per slug; `create` adds
      the row and surfaces the one-time plaintext without persisting it;
      `revoke` drops the row.
- [ ] Update `ProjectTokens` spec to assert it reads/writes via the store, that
      the plaintext shows once, and that confirm-before-revoke still holds.
- [ ] Implement `resources/dashboard/stores/tokens.js` keyed by slug, keeping the
      plaintext ephemeral (row metadata only in durable state).
- [ ] Refactor `ProjectTokens.vue` onto the store.
- [ ] Run `npm run test:vue` for the affected spec and get it green.

## Risks and Open Questions

- Depends on story 29 (Pinia foundation and store conventions) — execute that
  sprint first.
- Never store the plaintext token durably — it is shown once, then only its
  metadata (name, description, owner, last-used) lives in the store.
