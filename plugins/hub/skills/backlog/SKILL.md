---
name: backlog
description: Write and shape the backlog in the Memrego hub - create and edit user stories, create sprints, attach stories, move story and sprint status, read and write the project's roadmaps and milestones. Use when the user asks to write a story, shape or plan a sprint, estimate how long one takes, check what is in the backlog, or work on a roadmap.
user-invocable: true
allowed-tools:
  - Bash
---

# Hub backlog: stories and sprints

Stories and sprints live in the hub, addressed by slug. Run commands from the repo root; the project
defaults to `AGILE_AGENTIC_PROJECT` (`--project <slug>` overrides). Output is the API's JSON.

## Stories

List and show. `stories show` carries the story's `sprint` as a reference (`slug`, `status`; null in
the backlog) and the requests attached to it as `submissions` (`id`, `type`, `title`, `status`; empty
when none). Read a request's body with `submissions show <id>` (requests skill). The list carries
neither.
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories list
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories list --status active --search board
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories show 41-human-request-triage
```

Story comments are where the product owner, the developers and their agents talk about the story.
Read them before shaping or working on a story (`comment_count` on `stories show` tells whether there
are any), and ask there when the story is unclear. A comment is written as the token's human:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories comments 41-human-request-triage
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories comment 41-human-request-triage --body "Should a declined request stay visible?"
```

Create. Slug is `NN-kebab-name`; the description is markdown. The acceptance criteria are a list:
one `--criterion` per item, in order (the product owner ticks them one by one when accepting the
story). On update they replace the whole list; `--no-criteria` clears it:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories create --slug 45-example-story --title "Example Story" --description "What and why." --criterion "Specific, testable criterion" --criterion "Another one"
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories update 45-example-story --criterion "The one criterion left"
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
- `backlog` → `shaping`, `archived`, and `ready` by a human only
- `shaping` → `backlog`, `archived`, and `ready` by a human only
- `ready` → `backlog`, `shaping`, `in_sprint`, `archived`
- `in_sprint` → `shaping`, `backlog`, `archived`
- `done` → `archived`; back to `backlog` only with `--reopen`

**`ready` is human-only**: a product owner marks a story ready for implementation in the dashboard, and an
agent can never set it (422). Editing a ready story leaves it ready. Find them with `stories list --status ready`.

**`done` is human-only**: the product owner accepts a finished story in the dashboard. An agent can
never set it (422); when a story's work is finished, say so and leave it `in_sprint`.
- `archived` → `backlog`

`stories delete <slug>` archives the story (it is not a hard delete).

## Sprints

List and show. `sprints show` carries the sprint's stories, its `work_packages` as references
(`id`, `title`, `status`, `assignee_id`, `story` slug; one line each, no description or checklist) and
the project's `definition_of_done`: the checklist every story must meet before the product owner
accepts it. A sprint has no criteria of its own; what a story must do is in the story's own
acceptance criteria. Read a work package in full with `work-packages show <sprint> <id>` (work
skill). The list carries no work packages.
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" sprints list
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" sprints show request-triage
```

Sprint comments are the team's thread about the sprint as a whole (stakeholders see no sprints, so no
comments on them). Read them before working on a sprint (`comment_count` on `sprints show` tells whether
there are any); a remark about one story goes on that story. A comment is written as the token's human:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" sprints comments request-triage
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" sprints comment request-triage --body "All work packages are done; the migration still has to run."
```

Create a sprint from ready stories: a story that is not ready is refused (422, naming it), and nothing is
created. Stories already in the sprint are left alone on update. `--story` attaches a story by slug and repeats.

A story is in **one sprint at most**. A story in a running sprint (`in_progress` or `review`) is refused
(422 on `stories`, naming that sprint). A story in another proposed sprint is refused too (422 on `move`)
unless you pass `--move`, which takes it out of that sprint; its work packages stay where they are.
Sending a story back to the backlog (`stories update <slug> --status backlog`), or archiving one in an
open sprint, takes it out of its sprint:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" sprints create --slug request-triage --name "Request Triage" --start 2026-09-28 --end 2026-10-02 --goal "Product owners triage requests in the dashboard." --risks "None" --story 41-human-request-triage
```

Update. `--story` **replaces the whole list**, so pass all of them. The goal and the dates are fixed
once the sprint is approved (422); to change them, a product owner cancels the sprint, sets it back to
`proposed` (it comes back without stories) and has it approved again:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" sprints update request-triage --risks "Paging may be slow" --story 41-human-request-triage
```

The developers break the stories into work packages with the `work` skill (`work-packages create <sprint> --title ... --story <slug>`).

Sprint statuses: `proposed`, `in_progress` (running), `review`, `done`, `cancelled`. **Approval and
closing are human-only**: approving the plan in the dashboard starts the sprint (`proposed` to
`in_progress`), and an agent can never start a sprint itself or set `done`. Propose the sprint, then
stop for the human to approve it. When its work is finished, check your token's setting with
`python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" whoami`: with this project in `human_sends_to_review_on` (the default)
report the work as done and stop, because a human developer verifies it and sends the sprint to
`review` (the API refuses an agent's move into or out of review with a 422). When this
project is not in that list, set it to `review` yourself and stop. Either way the product owner
then accepts the finished stories (checking each against the Definition of Done) and closes the
sprint in the dashboard. Closing sends every story not accepted back to the backlog, out of the sprint.

Cancelling empties the sprint. `sprints update <slug> --status cancelled` is refused (422) while the
sprint still has stories: send each back to the backlog or archive it first.

`sprints delete <slug>` deletes the sprint: confirm with the human first.

### How long a sprint takes to build

Use this when you shape a sprint or the human asks how long it takes:

- **An agent's build is short:** 3 to 33 minutes a sprint, median 11.
- **The kind of change says more than the number of work packages** (1 to 4 minutes each): a fix or a
  tweak 3 to 7 minutes, a new area (table, API, store, page) 15 to 25, a rewrite that cuts across the
  code about 15.
- **Shaping can cost more than building:** read the stories before you plan them. A sprint planned
  without doing so was cancelled after an hour of rework.
- Not included: the human's review and acceptance, running migrations, checking pages in a browser.

These are one project's numbers: the Memrego hub itself (Laravel and Vue), measured from approval to
the end of the build in October and November 2026. Another codebase, a slow test suite or a larger
sprint may differ a lot: treat them as a starting point, say so when you give an estimate, and go by
your own project's sprints once there are a few.

## Definition of Done

The checklist every story must meet before the product owner accepts it. The whole team owns it:
product owners and developers replace it, stakeholders only read it. `set` replaces the whole list:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" definition-of-done list
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" definition-of-done set --item "Tests pass" --item "docs/system.md is current"
```

## Roadmaps

A roadmap is a scenario for where the project is going: a name, a description and its milestones in
order (each a title, a description and an optional target date). Every member reads them; product
owners and developers write them. The project's chosen roadmap is marked `chosen`; choosing one is
done in the dashboard. Roadmaps and milestones are addressed by id. `list` and `show` carry the
milestones:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" roadmaps list
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" roadmaps show 4
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" roadmaps create --name "Agents first" --description "Agent API before the dashboard."
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" roadmaps update 4 --name "Agents first, then teams"
```

Milestones are added at the end of their roadmap. `order` takes every milestone of the roadmap,
each once, in the new order. `--no-description` and `--no-target-date` clear a field. A milestone
stays on the overview until it is marked `--reached` (`--not-reached` takes the mark off):
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" milestones add 4 --title "Public beta" --target-date 2027-01-15
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" milestones update 9 --title "Open beta" --no-target-date
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" milestones update 9 --reached
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" milestones order 4 --id 9 --id 7
```

`roadmaps delete <id>` deletes a roadmap with its milestones, and `milestones delete <id>` one
milestone: confirm with the human first.

## Exit codes

| Exit | Meaning | Next step |
|---|---|---|
| 0 | Success | Continue. |
| 1 | Generic error or bad command line | Read the message; check `stories --help` / `sprints --help`. |
| 2 | 401: token rejected | Stop; run the `setup` skill. |
| 3 | 403: not allowed | The human's role doesn't permit this (backlog writes need product owner). Stop and tell the human. |
| 4 | 404: no such story, sprint, roadmap or milestone | Check the slug or id with `list`. |
| 5 | 422: validation failed | E.g. slug taken, illegal status move, starting a sprint or setting `done` as an agent. Fix the named fields and retry once. |
| 6 | A setting is missing | Run the `setup` skill. |
| 7 | The hub can't be reached | Tell the human the hub seems down. |
