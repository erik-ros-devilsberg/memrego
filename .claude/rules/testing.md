---
paths:
  - "tests/**"
  - "resources/dashboard/**/__tests__/**"
  - "plugins/hub/tests/**"
---

# Test conventions

- Method names: `test_` prefix describing the scenario (`test_only_product_owner_can_write`).
- Routes: the `route()` helper with route names, never hardcoded URLs, where the route is named.
- Auth: `Sanctum::actingAs()` for authenticated requests.
- Split tests by controller action (Index / Store / Update / Destroy).
- Access rights: test authenticated and unauthenticated access; for policies, each role's reach.
- Specific assertions: `assertOk()`, `assertCreated()`, `assertUnauthorized()`, `assertForbidden()`.
- Never run the full suite on its own; run a file or `--filter`. The human runs `composer gates` before a sprint starts; you run only the tests for the area you work on.

## Dashboard specs: check behaviour, not wording

A label can change without breaking a test.

- **Find by a fixed name.** Buttons carry `data-action`, tabs `data-tab`, fields `name`, parts of a page a
  `data-` attribute of their own (`data-panel`, `data-sprint`, `data-story-group`). Never find by label, text,
  `aria-label` or `title`. Use `action`, `actionNames` and `tab` from `resources/dashboard/test-find.js`.
- **Every new button gets a `data-action`**: a short verb for what it does (`edit-story`, `cancel`), without
  the name of the row it is on (find the row first). `ConfirmDialog` always has `confirm` and `cancel`.
- **No test exists only to check fixed text**: a heading, a label, a placeholder, an empty-list sentence.
- **Text may be checked where it is the behaviour**: data from the server or the store (a title, a name, a
  count, a date), a message the server sent back, and the reason something is refused or locked.
