---
sprint: Dashboard CSS Reorganisation into Generic Primitives
stories:
  - 26-dashboard-css-reorganisation
status: in-progress
created: 2026-07-16
---

## Goal

The dashboard stylesheet is a 993-line monolith of bespoke, near-duplicate rules that
imports the marketing site's CSS wholesale and collides with its `.card`. Rebuild it as
a small set of generic, token-driven primitives the whole dashboard composes from, so a
single token change restyles every component at once and components stop drifting out of
sync. This removes the marketing coupling (and the `.card` collision) at the source and
makes future visual changes a one-line edit instead of a rule hunt.

## Acceptance Criteria

- [ ] `resources/css/app.css` is an entry file only: a block of `@import` statements
      (base first, `mobile.css` last) followed by the global `.dashboard-shell` /
      sidebar / nav / main / shared-utility rules — no component or view rules.
- [ ] CSS is split into flat, one-file-per-concern partials in `resources/css/`:
      `base.css`, `buttons.css`, `cards.css`, `badges.css`, `forms.css`, `rows.css`,
      `modals.css`, `overview.css`, `project-detail.css`, `stories.css`, `sprints.css`,
      `submissions.css`, `auth.css`, `mobile.css`.
- [ ] `base.css` contains only the `:root` token set, `@font-face`, reset, and print
      globals — no component rules. It defines semantic tokens on top of the brand
      palette (e.g. `--surface`, `--surface-hover`, `--surface-solid`, `--border`,
      `--radius`, `--radius-sm`, `--muted`, `--danger`, `--success`).
- [ ] Generic primitives exist, each defined exactly once and reused everywhere:
      a single `.card` (+ `.card--link`), a single `.row` (list-row surface), a single
      `.modal` (+ overlay), a single `.badge`, one field/input/select treatment, and one
      button system (`.btn`, `.btn--primary`, `.btn--outline`, `.btn--danger`).
- [ ] Duplicate surfaces are collapsed onto primitives: the four list-row surfaces
      (`story-row`, `sprint-row`, `submission-row`, and the two `__confirm` boxes) become
      `.row`; the two modal overlays (`story-form__overlay`, `submission-form__overlay`)
      become one `.modal` shell; the marketing `.btn*` and the bespoke dashboard action
      buttons become the single `.btn` system.
- [ ] Class names are pure-generic (per decision): elements use the bare primitive class
      (`.card`, `.row`, `.modal`) by default. A semantic/specific class or modifier is
      added **only when that element needs something specific** — never by default, never
      "for the hell of it". A card with nothing special is just `.card`.
- [ ] Test assertions are unchanged; only element *locators* move off styling classes.
      The specs keep every existing assertion (behaviour, permissions, API contracts,
      state transitions) and are re-pointed to Vue-idiomatic handles: prefer
      `wrapper.emitted()`, `findComponent`, and role/text queries; use `data-testid`
      only as a fallback for a plain element with no role or text. No test selects an
      element by a bespoke styling class name.
- [ ] No hardcoded literals in component partials: every colour, radius, spacing, and
      typographic value references a `:root` token. Ad-hoc values from tonight
      (`rgba(88,111,124,.12)`, `#f59e0b`, repeated `0.4rem`/`0.5rem` radii) are replaced
      by tokens.
- [ ] The marketing `layout.css` and `components.css` are no longer imported anywhere;
      the brand tokens/fonts the dashboard needs live in the dashboard's own `base.css`.
      `.card` resolves only to the dashboard's `cards.css`.
- [ ] Tonight's counter-patches are gone, not preserved: the `.card { border: none }`
      fix, the `.card__title` colour/size override-as-fix, and the
      `.project-detail__section` surface re-declaration are replaced by the single
      primitive definitions.
- [ ] Change-once is demonstrable: editing one `:root` token (e.g. `--surface` or
      `--radius`) visibly restyles every card, row, and modal with no other edit — note
      the manual check performed in the sprint log.
- [ ] Total CSS rule count drops materially versus the 993-line monolith.
- [ ] `npm run test:vue` passes; `php artisan test` (Dashboard feature tests) passes.
- [ ] Manual render check: overview, project detail, one write form (story or
      submission), and the auth screens render correctly with the shared primitives and
      no horizontal overflow.

## Tasks

- [x] Inventory the monolith: map every rule in `app.css` to a target partial and to the
      primitive it collapses into; list each test/JS class-selector coupling to migrate.
- [x] Update the Vitest specs first: keep every assertion, re-point the class-name
      locators across the 11 spec files to `emitted()` / `findComponent` / role / text
      queries (`[role="status"]`, button-by-label). No `data-testid` was needed — every
      target had a role or visible text.
- [x] Implement `base.css`: brand tokens + `@font-face`, the semantic token layer, reset,
      typography. Marketing `layout.css`/`components.css` no longer imported (whole
      `devilsberg/` copy deleted).
- [x] Implement the primitives, one partial each: `buttons.css` (uses `--success`, the
      old `.btn` referenced the undefined `--forest-green`), `cards.css`, `rows.css`,
      `modals.css`, `badges.css`, `forms.css` — all tokenised, defined once.
- [x] Implement the view partials (`overview`, `project-detail`, `stories`, `sprints`,
      `submissions`, `auth`) holding only view-specific layout; `app.css` is now the
      import manifest + global shell; responsive lives in `mobile.css`.
- [x] Update the Vue templates to compose the generic primitives + modifiers; removed the
      collapsed bespoke surface/button classes (logout & retry became `.btn`).
- [x] Green both suites; change-once evidenced by token-consumer counts.

## Execution notes (2026-07-16)

- **Suites green:** `npm run test:vue` → 50/50; `php artisan test` → 272/272. Vite
  production build succeeds (CSS 12.06 kB / 2.82 kB gzip).
- **Brand-guard tests updated** to the split layout: `BrandComponentsTest` and
  `BrandFoundationTest` now concatenate all `resources/css/*.css` partials and read
  `css/base.css`; class list refreshed to the generic primitives. `AuthLayoutTest`
  unaffected (`app.css` entry + `auth-layout` unchanged).
- **Change-once:** components carry no raw literals (only `base.css` holds values);
  token consumers — `--muted`×32, `--danger`×14, `--border`×9, `--success`×8, `--radius`×4
  — so editing one `:root` token restyles every consumer.
- **Not done here (human gate):** the live in-browser render pass across overview /
  detail / form / auth. jsdom applies no CSS, so tests can't cover visual output; this
  needs a real browser and is left for review.

## Risks and Open Questions

- **Test coupling is broad (~30 selectors, 11 spec files).** Migrating to `data-testid`
  is the bulk of the churn; do it first (red) so the refactor has a stable contract to
  hit. Risk of a missed selector — the green run catches it.
- **Latent bug: `--forest-green` is referenced by the marketing `.btn` but never
  defined in the tokens.** The consolidated `.btn` must use a defined token
  (`--sea-green`/`--success`); confirm primary buttons keep an intended colour.
- **Visual normalisation is intended, not a regression.** Collapsing four row variants
  and two button systems will shift some pixels toward consistency; the manual render
  check is the guard, not pixel-parity.
- **Feature tests may assert markup too** — `php artisan test` includes
  `tests/Feature/Dashboard`; confirm none assert on the removed classes before finishing.
- **Font/asset paths** in the marketing `base.css` point at `/fonts/...`; ensure the
  folded-in `@font-face` rules keep working paths so type doesn't silently fall back.
