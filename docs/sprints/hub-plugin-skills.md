---
sprint: Hub Plugin Skills
stories:
  - 40-agent-skills-and-cli
status: planned
created: 2026-09-25
---

## Goal

Package the hub CLI as an installable Claude Code plugin with a few capability skills, so an agent
in any repo (starting with this one) can file requests, shape the backlog and work its sprint tasks
through the hub. This is the step that lets the hub be developed through the hub.

Depends on: `hub-cli`.

## Acceptance Criteria

- [ ] The repo root has `.claude-plugin/marketplace.json` listing the `hub` plugin
      (`plugins/hub/.claude-plugin/plugin.json`), installable with `/plugin marketplace add` +
      `/plugin install hub@<marketplace>`. The plugin name differs from `agl`, so both can be
      installed side by side (and with `agile`).
- [ ] Four skills under `plugins/hub/skills/`, each with a description specific enough that the agent
      picks the right one:
  - `setup`: resolves the project slug, writes the `AGILE_AGENTIC_*` keys to the repo's `.env`
    (asks for the token, never echoes it), checks `.env` is gitignored, runs `hub whoami` and
    confirms the token's scope includes the project.
  - `requests`: submissions (list, file a bug or feature, update, link to a story).
  - `backlog`: stories and sprints (create, update, attach stories to a sprint, status changes;
    notes that approval is human-only).
  - `work`: list my tasks, claim, start (`in_progress`), finish, hand back.
- [ ] Each skill body lists the CLI commands it uses with one worked example each, and states what
      each exit code means for the agent's next step (e.g. 3 → stop and tell the human; 5 → fix the
      named fields and retry).
- [ ] Skills call the CLI via `${CLAUDE_PLUGIN_ROOT}/bin/hub`, never a hardcoded path.
- [ ] `docs/system.md` has a new section on the agent plugin: what's where, how it's installed and
      configured, the exit-code contract, the route-manifest test.
- [ ] Smoke test, human-run: with central-planning registered as a hub project and a token issued,
      the `setup` skill passes and `work` lists tasks in this repo.

## Tasks

- [ ] Verify the plugin/marketplace manifest format and `${CLAUDE_PLUGIN_ROOT}` against the current
      Claude Code plugin docs before writing them
- [ ] Write the plugin manifest and repo marketplace entry
- [ ] Write the `setup`, `requests`, `backlog` and `work` skills
- [ ] Write a Python test asserting every CLI command named in a skill exists (catches skill/CLI drift)
- [ ] Update `docs/system.md`
- [ ] Hand the smoke-test steps to Erik (registration and token issuing touch the dev DB)

## Risks and Open Questions

- **The marketplace lives in a private repo.** Installing in other agent repos needs git access to
  central-planning. That's fine for your own machines; a problem for third-party agents later.
- **This sprint has no automated test for skill quality.** Whether the agent picks the right skill
  is judged in the smoke test, not asserted.
- **Two backlogs.** After this, stories can live in both `docs/user-stories` and the hub. Moving the
  agile flow into the hub is a follow-up story, not this sprint.
