---
paths:
  - "resources/css/**"
  - "resources/dashboard/**"
---

# Frontend conventions

- **CSS uses the generic set only.** The baseline is the primitives listed in `docs/system.md`
  ("CSS architecture"); read that section before any CSS work. Use the bare primitive; add a modifier or
  element only for a real visual variant; never a class per component and never a rule that patches a
  primitive from outside. A layout fix goes into the primitive. Ask the human before adding a new primitive.
- **Destructive actions need confirmation.** Anything that revokes, removes or deletes goes through the
  shared `ConfirmDialog.vue` before it fires — never straight from the button, never the browser's
  native `confirm()`.
- **State shape follows the requests module** (the reference; see `docs/system.md`, "The requests
  store"). A store is a Pinia options store (`state`/`getters`/`actions`) and owns its page state (the
  open item, dialog, selection, last failure). A component's own state is one `reactive` `state` object,
  never a set of `ref()`s; it reads store rows through computed and never copies them. When a module is
  reworked to this shape, move all of it, not part.
- **Leave no dead code.** When a change replaces code, delete what it replaced in the same change:
  unused functions, exports, props, emits, helpers and the tests that only covered them.
- CSRF: writes from the SPA echo the `XSRF-TOKEN` cookie as `X-XSRF-TOKEN`, read inline — no cookie
  library (see `docs/system.md`, "SPA session auth and CSRF").
