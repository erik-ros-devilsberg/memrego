---
story: Role vocabulary rename (agile roles)
created: 2026-07-02
---

## Description

The app's roles are named as implementation labels (`team`, `client`) rather than agile roles, which makes the user stories and the code speak different languages. This story aligns the codebase with agile vocabulary so stories and permissions read the same way.

**Scope note:** the mapping below is the assumed default (chosen while Erik was away). Confirm/adjust on review before shaping — especially the `agent` decision.

## Role mapping

Roles live in two mechanisms today; both are in scope:

- **Global flags** on `users`: `is_admin`, `is_agent`.
- **Per-project pivot** `project_user.role`, currently `team | client`.

| Current | Becomes | Mechanism | Rationale |
|---|---|---|---|
| pivot `team` | `product-owner` | pivot role | This role authors stories and approves sprints — a product-owner function. |
| pivot `client` | `stakeholder` | pivot role | Agile term for someone with interest in the project who submits requests but does not own the backlog. |
| _(new)_ | `developer` | pivot role | New role for a human who executes work (writes code, updates sprint progress) but does **not** own the backlog or approve sprints. See note below. |
| `is_agent` | **unchanged** | global flag | "Agent" is an auth mechanism (Sanctum token, no password, scoped abilities), not merely an agile role. Renaming it would muddy `make:agent`, `agent:token`, and the agent API contract. |
| `is_admin` | **unchanged** | global flag | System-level superuser, not an agile role. Kept as-is per Erik. |

**Auth and agile role are orthogonal.** The pivot role is what you *do* (product-owner / developer / stakeholder); the auth mechanism is *how you log in* (human password+2FA vs agent token). A `developer` is a human doing execution work; an agent doing the same work is authorized separately via its token abilities. Adding `developer` does not change how agents are authorized.

## Acceptance Criteria

- The `project_user.role` column accepts `product-owner`, `developer`, and `stakeholder`; the migration comment is updated to `// product-owner | developer | stakeholder`.
- A data migration rewrites existing rows: `team → product-owner`, `client → stakeholder`. No existing rows map to `developer` — it is a new, initially-unused value. Migration is reversible (down() maps back).
- All policy checks that compare `membership(...) === 'team'` (in `ProjectPolicy`, `SprintPolicy`, `UserStoryPolicy`) are updated to `=== 'product-owner'`. Any `'client'` comparisons become `'stakeholder'`.
- `developer` authority is defined in the policies: a developer can **read** the project's stories/sprints and **update sprint progress** (execute/report — the same surface an agent updates via token abilities), but **cannot** author/prioritize the backlog or approve sprints (those stay product-owner-only). Where no human-execution endpoint exists yet, it is enough that a developer is granted no more than a product-owner and no less than a stakeholder — do not silently give `developer` product-owner powers.
- `is_agent` / `is_admin` and all their usages are left unchanged.
- Any console commands, factories, and seeders that assign `'team'` / `'client'` are updated to the new values.
- `CLAUDE.md` "Auth model → Roles" line is updated to: admin (system superuser), product-owner (owns backlog for their projects), stakeholder (their projects only, submits requests), agent (scoped API access).
- Existing tests that reference `'team'` / `'client'` pivot values are updated; the suite passes green.
- No behavioural change beyond the rename — same users retain the same authority under the new names.

## Notes

- Stories 14 and 16 already use the new vocabulary ("product owner", "client/stakeholder"); this story makes the code match them. Once merged, story 16's "client" submitter maps to the `stakeholder` pivot role.
- Confirm before shaping whether `client` should become `stakeholder` or stay `client` — Erik flagged only `team` explicitly; `stakeholder` is the assumed agile equivalent.
