---
name: backlog
description: Write and shape the backlog in the Central Planning hub - create and edit user stories, create sprints, attach stories and acceptance criteria, move story and sprint status. Use when the user asks to write a story, shape or plan a sprint, or check what is in the backlog.
user-invocable: true
allowed-tools:
  - Bash
---

# Hub backlog: stories and sprints

Stories and sprints live in the hub, addressed by slug. Run commands from the repo root; the project
defaults to `AGILE_AGENTIC_PROJECT` (`--project <slug>` overrides). Output is the API's JSON.

## Stories

List and show:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories list
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories list --status active --search board
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories show 41-human-request-triage
```

Create. Slug is `NN-kebab-name`; description and acceptance criteria are markdown:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories create --slug 45-example-story --title "Example Story" --description "What and why." --acceptance-criteria "- Specific, testable criterion"
```

For multi-line text, pass it through a quoted heredoc so the shell leaves it alone:
```bash
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories create --slug 45-example-story --title "Example Story" \
  --description "$(cat <<'EOF'
Several paragraphs of markdown.
EOF
)"
```

Edit or move status. Only the options you pass change:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories update 45-example-story --status shaping
```

Story statuses and allowed moves:
- `backlog` → `shaping`, `in_sprint`, `archived`
- `shaping` → `backlog`, `in_sprint`, `archived`
- `in_sprint` → `shaping`, `backlog`, `archived`
- `done` → `archived`; back to `backlog` only with `--reopen`

**`done` is human-only**: the product owner accepts a finished story in the dashboard. An agent can
never set it (422); when a story's work is finished, say so and leave it `in_sprint`.
- `archived` → `backlog`

`stories delete <slug>` archives the story (it is not a hard delete).

## Sprints

List and show:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" sprints list
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" sprints show request-triage
```

Create a sprint from shaped stories. `--criterion` (open) and `--done-criterion` (met) build the
acceptance criteria in the order given; `--story` attaches a story by slug. Both repeat:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" sprints create --slug request-triage --name "Request Triage" --start 2026-09-28 --end 2026-10-02 --goal "Product owners triage requests in the dashboard." --risks "None" --criterion "A product owner can promote a request" --criterion "Developers see no triage controls" --story 41-human-request-triage
```

Update. `--criterion`/`--done-criterion` and `--story` **replace the whole list**, so pass all of them:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" sprints update request-triage --done-criterion "A product owner can promote a request" --criterion "Developers see no triage controls"
```

The developers break the stories into work packages with the `work` skill (`work-packages create <sprint> --text ... --story <slug>`).

Sprint statuses: `proposed`, `approved`, `in_progress`, `review`, `done`, `cancelled`. **Approval and
closing are human-only**: an agent can never set `approved` or `done`. Propose the sprint, then stop
for the human to approve it in the dashboard. When its work is finished, set it to `review` and stop:
the product owner accepts the finished stories and closes the sprint in the dashboard.

`sprints delete <slug>` deletes the sprint: confirm with the human first.

## Exit codes

| Exit | Meaning | Next step |
|---|---|---|
| 0 | Success | Continue. |
| 1 | Generic error or bad command line | Read the message; check `stories --help` / `sprints --help`. |
| 2 | 401: token rejected | Stop; run the `setup` skill. |
| 3 | 403: not allowed | The human's role doesn't permit this (backlog writes need product owner). Stop and tell the human. |
| 4 | 404: no such story or sprint | Check the slug with `list`. |
| 5 | 422: validation failed | E.g. slug taken, illegal status move, `approved` or `done` set by an agent. Fix the named fields and retry once. |
| 6 | A setting is missing | Run the `setup` skill. |
| 7 | The hub can't be reached | Tell the human the hub seems down. |
