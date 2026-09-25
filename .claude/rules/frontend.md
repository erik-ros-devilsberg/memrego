---
paths:
  - "resources/css/**"
  - "resources/dashboard/**"
  - "resources/views/**"
---

# Frontend conventions

- **CSS is lean.** Built on the BEM CSS from `../devilsberg.com/src/css/`; adapt and extend it rather
  than fork it. Reuse shared classes instead of minting one per component: every card or panel surface
  uses the single `.card` class (no `.project-card` and the like). Add a modifier only for a real visual
  variant, and prefer extending an existing rule over a new block.
- **Destructive actions need confirmation.** Anything that revokes, removes or deletes goes through the
  shared `ConfirmDialog.vue` before it fires — never straight from the button, never the browser's
  native `confirm()`.
- CSRF: writes from the SPA echo the `XSRF-TOKEN` cookie as `X-XSRF-TOKEN`, read inline — no cookie
  library (see `docs/system.md`, "SPA session auth and CSRF").
