---
story: Brand-Aligned Dark Redesign
created: 2026-07-02
---

## Description

The hub's visual design does not match the Devilsberg brand. The brand is dark-first — Onyx (`#0a0a10`) is the dominant color for backgrounds, navigation, cards, and forms, with Ghost White text — but the app was built light-first (`base.css` sets a ghost-white body with white cards). It reads as a generic light dashboard, not a Devilsberg product.

On top of the inverted theme, the visual foundation is incomplete:

- **Brand fonts are absent.** No font files exist in `public/fonts/`. Only Lemon Milk *Medium* is declared as an `@font-face` (and it 404s); Open Sans is not wired at all (`--font-body` falls back to `system-ui`). The brand requires Lemon Milk (Light/Medium/Bold), Open Sans, and Streetag.
- **The auth flow has no design.** `login.blade.php` is raw unstyled HTML, and both two-factor pages (`two-factor-challenge`, `two-factor-setup`) load no CSS at all. These are the first screens a human sees.
- **Design tokens have drifted from the brand.** `base.css` invents a non-brand `--forest-green`, sets `--sea-green` to `#0F9044` instead of the brand `#058C42`, and hub CSS is littered with non-brand fallback hex values (`#6b7280`, `#c026d3`, `#9aa5b1`) that render off-brand wherever a variable is missing.
- **Vue components assume light mode.** The ~585 lines of hub CSS and all 9 dashboard components bake in white/ghost backgrounds, light borders, and dark-on-light text — so a correct fix is a re-theme, not a variable swap.

The authoritative reference is the Devilsberg brand guide (`../private-claude-plugins/devilsberg-brands/brands/devilsberg/brand.md`). Brand assets (fonts, logos) can be sourced from `../devilsberg.com`.

## Acceptance Criteria

- `public/fonts/` contains the brand font files and `@font-face` declarations exist for Lemon Milk (Light 300, Medium 500, Bold 700), Open Sans, and Streetag; titles render in Lemon Milk and body text in Open Sans with no 404s.
- `base.css` is dark-first: `body` background is Onyx (`--onyx: #0a0a10`) with Ghost White (`--ghost-white: #f7f7ff`) text.
- All color tokens in `base.css` match the brand guide exactly; the invented `--forest-green` token is removed and `--sea-green` is `#058C42`.
- All non-brand fallback hex values are removed from the hub stylesheet; components reference brand tokens only.
- All 9 Vue dashboard components render correctly against the dark theme — cards, rows, badges, modals, and form controls have sufficient contrast and match the brand's component patterns (Onyx cards/forms, Blue Slate borders, Hot Fuchsia CTAs/links, Sea Green success).
- The auth flow is styled: `login.blade.php` and both two-factor views use a shared, brand-aligned dark layout that loads the central stylesheet.
- Form-control classes used by the Vue components but currently undefined (e.g. `field__input`, `field__label`, `checklist__remove`, `story-row__status-select`) are defined and styled.
- Key text/background pairings meet the WCAG AA contrast ratios documented in the brand guide's Accessibility section.
- The Devilsberg logo (white variant on Onyx) appears in the dashboard shell header.
