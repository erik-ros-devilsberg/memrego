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
