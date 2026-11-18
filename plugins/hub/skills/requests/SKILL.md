---
name: requests
description: Read, file and triage requests (bug reports and feature requests, called submissions in the API) in the Memrego hub. Use when the user mentions requests, bugs, feature requests or the request queue, or when an agent finds a bug worth reporting.
user-invocable: true
allowed-tools:
  - Bash
---

# Hub requests

A request (API: submission) is what someone asks of a project: a `bug` or a `feature`, with a title
and a body. Anyone on the project may file one. Its status says whether it needs attention: `new`
(needs a decision), `promoted` (a story is attached: we are doing it), `done` (that story is done),
`declined` (we are not). The status follows the story: attaching one promotes the request (or makes
it `done` if the story is), finishing the story makes it `done`, detaching returns it to `new`. The
product owner may also set `new`, `declined` or `done` by hand, with or without a story; an attached
story stays, and its next status change sets the status again.

The token acts as its human and only reaches the project(s) it was minted for. Run commands from the
repo root; the project defaults to `AGILE_AGENTIC_PROJECT` (`--project <slug>` overrides).
Output is the API's JSON.

## Commands

List the queue (a product owner sees all, anyone else only their own); narrow it with `--status`
(one status, or `active` for new and promoted), `--type` and `--search` (title or body):
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions list
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions list --status new --type bug --search login
```

Show one. Its `images` list each image's `id`, size and `url` (the image endpoint, which needs the
token). Save one to a file to look at it:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions show 5
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions images get 5 3 shot.webp
```

Read its comments, newest first. Members discuss a request there, and the product owner may leave
instructions for agents: read them before working on a request or the story that answers it
(`comment_count` on every request read tells whether there are any). Agents only read comments:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions comments 5
```

Add an image (JPEG, PNG, GIF or WebP, at most 3 MB; the hub stores it as WebP), or remove one by its
id. Both need the right to edit the request (the submitter or the product owner):
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions images add 5 shot.png
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions images remove 5 3
```

File one (`--body` is markdown and optional):
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions create --type bug --title "Stories page does nothing" --body "Clicking a story shows no detail."
```

Attach the story that answers it (the story's numeric `id`, from `stories list`); this promotes it.
Detach it again, and the request goes back to `new`:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions attach 5 --story-id 1
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions detach 5
```

Decline a request, reopen it (back to `new`) or mark it done by hand, with or without a story; an
attached story stays attached. The `--reason` is optional and the requester sees it; the others clear it:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions decline 5 --reason "Out of scope for now"
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions reopen 5
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions done 5
```

Edit the text of a request (the submitter or the product owner, at any status):
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions update 5 --title "Stories page shows no detail"
```

Delete (hard delete, cannot be undone: confirm with the human first):
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" submissions delete 5
```

## Rules

- Triage (attach, detach, decline, reopen, done) is the product owner's decision. Propose it; only do it
  when the human asks or clearly delegated it.
- When a story is written for a request, attach it with `submissions attach`.
- Types: `bug`, `feature`. Statuses: `new`, `promoted`, `done`, `declined`.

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
