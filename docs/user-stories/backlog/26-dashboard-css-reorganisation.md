---
story: Dashboard CSS reorganisation
created: 2026-07-16
---

## Description

The dashboard stylesheet is a 993-line monolith (`resources/css/app.css`) full of
**bespoke, near-duplicate rules** — four separate list-row surfaces, several one-off
"confirm" boxes, two identical modal overlays, per-view headings and status labels,
each carrying its own copy of the same border / background / radius / colour values.
Because nothing is shared, a single visual change (say, the surface background or the
corner radius) means hunting down and editing many rules by hand, and components drift
out of visual sync. It also imports the public marketing site's `layout.css` +
`components.css` wholesale for three button classes, and collides with the marketing
`.card` (white blog card), which has been papered over with counter-overrides.

The goal is **not** to copy the monolith into more files. It is to build a small set of
**generic, token-driven primitives** the whole dashboard composes from, so that:

- Everything that is a card looks the same because it *is* the same `.card`.
- Every list row is one `.row`; every modal is one `.modal`; every badge one `.badge`.
- All colour, spacing, radius, and typography come from `:root` tokens, so changing one
  token restyles every component at once — no rule-hunting, no drift.
- Views hold only genuinely view-specific layout, composing the shared primitives
  rather than redefining surfaces.

Adopt the CREW-CRAFT planner's organisation as the vehicle
(`crew-craft-code/planner/src/assets/`): a flat directory of one-file-per-concern
partials, an entry file that is an `@import` block plus global shell/utility rules, a
`base.css` holding only tokens and fonts, and a dedicated `mobile.css`. Dropping the
marketing `components.css` import removes the `.card` collision at its source.

## Acceptance Criteria

- **One primitive per surface, reused everywhere.** A single `.card`, a single `.row`,
  a single `.modal`, a single `.badge`, a single field/input treatment, a single button
  treatment. The four list-row surfaces, the one-off confirm boxes, and the two modal
  overlays are collapsed onto these primitives; templates are updated to compose the
  shared classes (markup edits are expected and in scope).
- **Change-once proven.** Changing a single `:root` token — e.g. the surface
  background, `--radius`, or a brand colour — visibly restyles every component that uses
  it, with no other edits. All colour / radius / spacing / typography values in
  components reference tokens, not hardcoded literals.
- **No bespoke rule where a generic one fits.** A component gets its own rule only for a
  genuine visual variant (a modifier), not to re-declare a surface the primitive already
  provides. Tonight's counter-patches (`border: none`, the `.card__title` colour/size
  override-as-fix, the `.project-detail__section` surface re-declaration) are gone,
  replaced by the single primitive definition.
- **Marketing coupling removed.** `layout.css` and `components.css` are no longer
  imported; the button primitive is defined (tokenised) in the dashboard's own
  `buttons.css`; brand tokens/fonts live in one `base.css`. The `.card` collision is
  gone — `.card` resolves only to the dashboard's own definition.
- **Crew-craft file organisation.** `app.css` becomes an entry file: an `@import` block
  (base first, `mobile.css` last) plus only the global shell / utility rules. CSS is
  split into flat, one-file-per-concern partials: `base.css` (tokens + fonts only),
  `buttons.css`, `cards.css`, `badges.css`, `forms.css`, `rows.css`, `modals.css`,
  and the per-view files, plus `mobile.css` for responsive overrides.
- **Consistency, verified.** Overview, project detail, a write form, and the auth
  screens render with the shared primitives (intentional visual normalisation is
  acceptable where it removes drift); total CSS rule count drops materially versus the
  monolith; `npm run test:vue` passes.
