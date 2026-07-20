---
story: Agent tokens Pinia store
created: 2026-07-19
---

## Description

Following the store pattern established in story 29, give a project's **agent
tokens** their own Pinia store. Today `ProjectTokens.vue` fetches
`/api/projects/{slug}/tokens` into a local ref and create/revoke patch only that
local copy. Move this to a per-project store so the token list is a single
source of truth.

This entity has one special constraint: the plaintext token value is returned
**once** on creation and never again. The store must surface it to the creating
client for that one reveal without persisting it — a reload must drop it, as
today.

## Acceptance Criteria

- A `tokens` Pinia store keyed by project slug, following story 29's
  conventions.
- Actions cover load (cached per slug), create, and revoke; each mutates store
  state so the list reflects changes without a reload.
- `ProjectTokens.vue` reads/writes through the store, not direct API calls.
- On create, the one-time plaintext is revealed exactly once on the creating
  client (as now) and is not retained in store state across a reload.
- The `can_create` meta and per-row `can.revoke` flag are preserved; the
  scoping (developer/stakeholder see only their own; product-owner/admin see
  all) is driven by what the API returns, not re-derived.
- The revoke flow still routes through the shared `ConfirmDialog` before the
  store action fires.
- Loading/error states are handled; existing behaviour is unchanged and tests
  are green, with new store tests for the actions.
- No backend change.

## Notes

- Depends on story 29.
- Agent tokens are per project; key the store's state by slug.
- Do not store the plaintext token anywhere durable — it is shown once and then
  only its metadata (name, description, owner, last-used) lives in the store.
