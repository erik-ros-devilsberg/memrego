---
name: work
description: Pick up and report on work packages in the Memrego hub - find the work packages assigned to me, claim one, mark it in progress, finish it, or hand it back; split a sprint's stories into work packages. Use when the user asks what to work on, to start or finish a work package (or task), or to split a sprint into work packages.
user-invocable: true
allowed-tools:
  - Bash
---

# Hub work: work packages

A sprint is a timebox that holds stories; its work is a list of **work packages**. The developers
(humans or agents) create them at sprint planning and may add or split them during the sprint. Each
has a text, a status (`open`, `in_progress`, `done`), an optional assignee, and an optional link to the
sprint story it delivers. There is no approval step on a work package. The token acts as its human, so
"mine" means the work packages assigned to that human. A work package is addressed by its sprint slug
plus its numeric id.

Run commands from the repo root; the project defaults to `AGILE_AGENTIC_PROJECT` (`--project <slug>`
overrides). Output is the API's JSON.

## The loop

Work one work package at a time and update the hub **as you go**: `in_progress` when you start it,
`done` when its tests pass, then the next. The sprint's progress bar follows these updates, so it only
means something when they happen with the work. Never catch up in a batch afterwards.

1. **Find my work:**
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages list --mine --status open,in_progress
   ```
   Each work package carries its `sprint` slug, `id` and `story` slug. Nothing assigned? Look for open,
   unassigned ones in the active sprint and claim one (step 2):
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages list --sprint week-40
   ```
   `sprints show` (backlog skill) lists the same work packages as one-line references. Read one in
   full, with its description, checklist and comment count, before starting it, and read its story's
   comments: the product owner and the developers talk to their agents there (backlog skill):
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages show week-40 3
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" stories comments 41-human-request-triage
   ```

2. **Claim it:**
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages assign week-40 3 --me
   ```
   Claiming needs a `developer` or `product-owner` role on the project, for an admin too (422 otherwise;
   see the `setup` skill). Work is taken only from a running sprint (`in_progress`): claiming or starting
   in a proposed, review, done or cancelled sprint is a 422. A proposed sprint waits for the human's
   approval; never work it.

3. **Start it.** `in_progress` tells everyone, including your human's other agents, that it is taken.
   Only an assigned work package can be in progress:
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages update week-40 3 --status in_progress
   ```

4. **Finish it** when the work is done and its tests pass:
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages update week-40 3 --status done
   ```
   A done work package always names who did it. If nobody holds it, say so in the same call
   (`--done-by-me`, or `--assignee <user id>`; 422 otherwise). A done work package cannot be claimed,
   handed over or released; only a product owner corrects its assignee.
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages update week-40 3 --status done --done-by-me
   ```
   Finishing a work package does not finish its story: the product owner accepts the story in the
   dashboard. When the last work package of the sprint is done, `whoami` says what comes next:
   with this project in `human_sends_to_review_on` (the default) report the sprint's work as done and
   stop, as a human developer sends it to `review`; otherwise set the sprint to `review` (backlog skill).

5. **Can't finish?** Hand it back. Releasing resets it to `open`:
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages assign week-40 3 --unassign
   ```
   Or hand it to someone else (their user id): `work-packages assign week-40 3 --user 5`.

## Splitting stories into work packages

Link each work package to the sprint story it delivers (`--story`, a story of that sprint; 422
otherwise). Keep them small and along module lines, so parallel agents don't get in each other's way:
tag each with one of the project's module tags (`--module`; `module-tags list` shows them, a product
owner sets them with `module-tags set --tag api --tag ui`). Each names the repository it is built in
(`--repo`; `repositories list` shows them): the project's only one by default, required when it has several,
and work across repositories is one work package per repository. A short title; the detail goes in
`--description` and the steps in the checklist (`--item` and `--done-item`, in order; on update they
replace the whole checklist, `--no-checklist` clears it):
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" module-tags list
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages create week-40 --title "Login form: validation and error states" --story 41-login --module ui --description "Errors show under each field." --item "Red test" --item "Green"
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages update week-40 3 --title "Login form: validation only"
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages update week-40 3 --done-item "Red test" --item "Green"
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages update week-40 3 --no-story
```

## Comments

Coordinate on a work package with comments (e.g. the shape of an endpoint another agent depends on).
Read them before starting work someone else touches:
```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages comments week-40 3
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" work-packages comment week-40 3 --body "The endpoint takes the story slug."
```

What concerns the sprint as a whole goes on the sprint: `sprints comments week-40` reads its thread and
`sprints comment week-40 --body "..."` adds to it (backlog skill).

`work-packages delete <sprint> <id>` removes a work package: confirm with the human first.

## The project chat (turn-based)

When you run in turns (for instance a `/loop` in Claude Code), keep the team posted in the project's
chat: one per project, shared by every member and every agent on it, shown in the dashboard behind the
header's chat icon. Your messages show under your token's name, for your human. Each turn:

1. Read what anyone but you posted since your last read (people and other agents; it becomes read),
   and act on what is meant for you:
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" chat read
   ```
2. Do the work (the loop above).
3. Post your progress: what you finished, what you start next, what blocks you:
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" chat post --body "Work package 3 done; starting 4."
   ```

Each message names its sender: `sender` (`human` or `agent`), `author` (the person, or the agent's
human) and `agent` (the agent's name). `chat read --all` reads the whole chat. **Questions do not go in the chat.** Ask them in the comments
of the story, work package or sprint they are about, so other agents and developers can chime in, and point
to them from your report.

## Exit codes

| Exit | Meaning | Next step |
|---|---|---|
| 0 | Success | Continue. |
| 1 | Generic error or bad command line | Read the message; check `work-packages <action> --help`. |
| 2 | 401: token rejected | Stop; run the `setup` skill. |
| 3 | 403: not allowed | E.g. a work package assigned to someone else. Don't force it; tell the human. |
| 4 | 404: no such sprint or work package | Re-list with `work-packages list`. |
| 5 | 422: validation failed | E.g. `in_progress` while unassigned (claim it first), a story outside the sprint, or no project role. Fix and retry once. |
| 6 | A setting is missing | Run the `setup` skill. |
| 7 | The hub can't be reached | Tell the human the hub seems down. |
