---
paths:
  - "app/**"
  - "routes/**"
  - "database/**"
  - "config/**"
---

# PHP conventions

- PSR-4 autoloading. Format with Pint (`vendor/bin/pint`); 4-space indent (2 for YAML).
- Classes PascalCase (`SprintController`); methods and variables camelCase; DB columns snake_case.
- Group imports by type (models, requests, resources).
- Controllers authorize with policies and return explicit HTTP status codes; errors via
  `response()->json()` with an explicit status.
- Models declare `$fillable`; relationship methods are named after the relation.
- Every resource follows the policy pattern in `docs/system.md` ("Data model and the policy pattern").
