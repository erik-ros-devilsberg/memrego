---
sprint: Hub CLI
stories:
  - 40-agent-skills-and-cli
status: in-progress
created: 2026-09-25
---

## Goal

Give agents one dependable command-line client for the whole `/api/agent` surface, so skills (next
sprint) never hand-build URLs, auth headers or JSON. Python standard library only, so it runs in any
agent repo whatever its stack. The file-based `agile` plugin stays as-is; switching the agile flow
over to the hub is a later story.

## Acceptance Criteria

- [x] `plugins/hub/` holds a Python package (stdlib only, Python 3.9+) run as
      `python3 plugins/hub/bin/hub <resource> <action> ...`: a `core` module (config, HTTP, errors,
      output) plus one module per resource (`whoami`, `submissions`, `stories`, `sprints`, `tasks`).
- [x] One command per `/api/agent` route (22):
  - `whoami`
  - `submissions list|show|create|update|delete`
  - `stories list|show|create|update|delete`
  - `sprints list|show|create|update|delete`
  - `tasks list` (project-wide, `--mine`, `--status a,b`), `tasks list --sprint <slug>`,
    `tasks create|update|delete|assign`
- [x] Config: `AGILE_AGENTIC_ACCESS_TOKEN`, `AGILE_AGENTIC_API_URL`, `AGILE_AGENTIC_PROJECT`, read
      from the environment first, then from the current repo's `.env`. `--project <slug>` overrides
      the project per call. A missing value names the variable, never its content.
- [x] Request bodies come from named options only (`--title`, `--status`, `--body`, ...). Sprint
      acceptance criteria use a repeatable `--criterion "<text>"`; sprint stories use a repeatable
      `--story <slug>`. There is no raw-JSON input.
- [x] Success: the API's JSON goes to stdout (pretty-printed) and the exit code is 0. Delete prints nothing and exits 0.
- [x] Failure: a one-line message on stderr and a distinct exit code: 1 generic, 2 → 401,
      3 → 403, 4 → 404, 5 → 422 (the field errors listed), 6 config missing, 7 network.
- [x] The token never appears on stdout, stderr or in exception text, including in the config-error
      and network-error paths.
- [x] `plugins/hub/routes.json` maps each CLI command to its method and URI. A Python test fails when a
      command is missing from the manifest or vice versa; a PHP test fails when an `api/agent/*` route
      is missing from the manifest or vice versa.
- [x] `hub --help` and `hub <resource> --help` list every command and option.

## Tasks

- [x] Write Python `unittest` tests for `core`: config precedence (env over `.env`, `--project` over
      both), the auth and accept headers, the HTTP-status-to-exit-code mapping, 422 error formatting,
      and the token being absent from all output (use a fake HTTP layer, no network)
- [x] Write Python tests per resource module: each command builds the right method, URI and body
      (repeatable options become arrays; `--mine` becomes `assignee=me`)
- [x] Write the Python manifest-coverage test (CLI commands ↔ `routes.json`)
- [x] Write `tests/Feature/AgentCliRouteManifestTest.php`: every `api/agent/*` route ↔ `routes.json`
      (routes are mostly unnamed, so match on method + URI)
- [x] Implement `core` (config loader, `urllib` HTTP wrapper, error type with exit codes, JSON output)
- [x] Implement the resource modules and the `bin/hub` entry point (`argparse` subcommands)
- [x] Write `routes.json`
- [x] Document how to run the Python tests (`python3 -m unittest discover plugins/hub/tests`) in
      CLAUDE.md Commands

## Risks and Open Questions

- **Config names:** `AGILE_AGENTIC_ACCESS_TOKEN` is already in this repo's `.env`. `_API_URL` and
  `_PROJECT` follow the same prefix; they are proposed names, not yet added.
- **`agl`** in `../private-claude-plugins` is an earlier, unfinished API client (never smoke tested).
  This sprint doesn't touch it or depend on it. What happens to it is open.
- **`.env` parsing is hand-rolled** (stdlib has no dotenv). The plan handles `KEY=value`, quotes and
  comments only; exotic `.env` syntax is out of scope.
- **Python version floor 3.9.** Lower means giving up some typing syntax; higher shuts out older
  servers.
