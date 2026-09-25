---
story: Agent Skills and CLI
created: 2026-09-25
---

## Description

Agents can reach the hub through `/api/agent/*`, but every agent repo would
have to work out the auth header, the URLs and the JSON bodies by itself. This
story ships a Claude Code plugin from this repo that gives agents skills for the
hub, backed by a small CLI that wraps the agent API.

The first use is building the hub with the hub: register central-planning as a
project, issue a token, and let agents working in this repo pull and report
their work through the plugin. The scope is what that needs: requests
(submissions), stories and sprints (including sprint tasks).

Decisions:

- **Plugin in this repo**, so the API and its client are versioned together. A
  test fails when an `/api/agent` route in scope has no CLI command.
- **CLI in Python, standard library only**, laid out as a small package: a
  `core` module (config, HTTP, auth, errors) plus one module per resource. The
  target repo's stack does not matter: the agent calls the CLI as a command, it
  never imports it.
- **Skills per capability, not per action.** Every skill's description stays
  in the agent's context, so a few broad skills beat one per endpoint. The
  one-command-per-endpoint mapping lives in the CLI and is listed in each
  skill's body.
- **No code generation per environment.** The setup skill writes config only.

## Acceptance Criteria

- The repo contains a Claude Code plugin (manifest plus marketplace entry) that
  an agent repo can install from this repo.
- The CLI exposes one command per in-scope `/api/agent` route:
  - `whoami`
  - submissions: list, show, create, update, delete
  - stories: list, show, create, update, delete
  - sprints: list, show, create, update, delete
  - sprint tasks: list per sprint, list per project, create, update, delete,
    assign
- Commands print the API's JSON to stdout and exit 0 on success. On an HTTP
  error they print the status and the API's message to stderr and exit
  non-zero, so an agent can tell 401, 403, 404 and 422 apart.
- Request bodies are built from named options (`--title`, `--status`, ...), never
  from hand-written JSON.
- The token is read from the environment variable `HUB_TOKEN`, or from a
  gitignored local config file; the base URL likewise from `HUB_URL` or the
  config file. The environment wins. The token never appears in output or in
  error messages.
- Skills:
  - `hub-setup`: writes the local config (base URL, where the token lives),
    makes sure the file is gitignored, and checks the connection with
    `whoami`.
  - `hub-requests`: submissions.
  - `hub-backlog`: stories and sprints.
  - `hub-work`: pick up the sprint tasks assigned to me, move them through
    `in_progress` and `done`, and hand them back.
- Each skill body lists the CLI commands it uses, with an example call.
- Tests (Python `unittest`, stdlib) cover `core`: config precedence, auth
  header, the error-to-exit-code mapping, and the token never being printed.
- A PHP test lists the in-scope `api/agent` routes and fails when one has no
  CLI command.
- `docs/system.md` gains a section on the plugin: layout, install, config.

## Out of scope

- Registering central-planning as a project and issuing its token. Erik does
  that by hand (dev database).
- Changing the agile plugin flow. `docs/user-stories` stays the local source for
  now; moving that flow into the hub is a follow-up story once this has been used.
- Endpoints outside requests, stories and sprints.
