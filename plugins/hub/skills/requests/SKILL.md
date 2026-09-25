---
name: requests
description: Read, file and triage requests (bug reports and feature requests, called submissions in the API) in the Central Planning hub. Use when the user mentions requests, bugs, feature requests or the request queue, or when an agent finds a bug worth reporting.
user-invocable: true
allowed-tools:
  - Bash
---

# Hub requests

A request (API: submission) is what someone asks of a project: a `bug` or a `feature`, with a title
and a body. Anyone on the project may file one. The product owner triages it: status `new` →
`promoted` or `declined`, and optionally links the story that answers it.

The token acts as its human and only reaches the project(s) it was minted for. Run commands from the
repo root; the project defaults to `AGILE_AGENTIC_PROJECT` (`--project <slug>` overrides).
Output is the API's JSON.

## Commands

List the queue (a product owner sees all, anyone else only their own):
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions list
```

Show one:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions show 5
```

File one (`--body` is markdown and optional):
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions create --type bug --title "Stories page does nothing" --body "Clicking a story shows no detail."
```

Triage: promote or decline:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions update 5 --status promoted
```

Link the story that answers it (the story's numeric `id`, from `stories list`), or remove the link:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions update 5 --story-id 1
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions update 5 --unlink-story
```

Edit the text of a request still `new` (after triage only the story link can change):
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions update 5 --title "Stories page shows no detail"
```

Delete (hard delete, cannot be undone: confirm with the human first):
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions delete 5
```

## Rules

- Triage (status, story link) is the product owner's decision. Propose it; only do it when the human
  asks or clearly delegated it.
- When a story is written for a request, link it with `--story-id`.
- Types: `bug`, `feature`. Statuses: `new`, `promoted`, `declined`.

## Exit codes

| Exit | Meaning | Next step |
|---|---|---|
| 0 | Success | Continue. |
| 1 | Generic error or bad command line | Read the message; check `submissions <action> --help`. |
| 2 | 401: token rejected | Stop; run the `setup` skill. |
| 3 | 403: not allowed | The human's role doesn't permit this (e.g. triage needs product owner). Stop and tell the human. |
| 4 | 404: no such request | Check the id with `submissions list`. |
| 5 | 422: validation failed | The message names each bad field; fix those and retry once. |
| 6 | A setting is missing | Run the `setup` skill. |
| 7 | The hub can't be reached | Tell the human the hub seems down. |
