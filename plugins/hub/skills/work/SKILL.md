---
name: work
description: Pick up and report on sprint tasks in the Central Planning hub - find the tasks assigned to me, claim one, mark it in progress, finish it, or hand it back. Use when the user asks what to work on, to start or finish a task, or to split a sprint into tasks.
user-invocable: true
allowed-tools:
  - Bash
---

# Hub work: sprint tasks

A sprint's work is a list of tasks. Each has a text, a status (`open`, `in_progress`, `done`) and an
optional assignee. The token acts as its human, so "mine" means the tasks assigned to that human. A
task is addressed by its sprint slug plus its numeric id.

Run commands from the repo root; the project defaults to `AGILE_AGENTIC_PROJECT` (`--project <slug>`
overrides). Output is the API's JSON.

## The loop

1. **Find my work:**
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" tasks list --mine --status open,in_progress
   ```
   Each task carries its `sprint` slug and `id`. Nothing assigned? Look for open, unassigned tasks
   in the active sprint and claim one (step 2):
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" tasks list --sprint request-triage
   ```

2. **Claim it:**
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" tasks assign request-triage 3 --me
   ```

3. **Start it.** `in_progress` tells everyone, including your human's other agents, that it is taken.
   Only an assigned task can be in progress:
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" tasks update request-triage 3 --status in_progress
   ```

4. **Finish it** when the work is done and its tests pass:
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" tasks update request-triage 3 --status done
   ```

5. **Can't finish?** Hand it back. Releasing resets it to `open`:
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" tasks assign request-triage 3 --unassign
   ```
   Or hand it to someone else (their user id): `tasks assign request-triage 3 --user 5`.

## Splitting a sprint into tasks

```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" tasks create request-triage --text "Write feature tests for promoting a request"
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" tasks update request-triage 3 --text "Write feature tests for promote and decline"
```

`tasks delete <sprint> <id>` removes a task: confirm with the human first.

## Exit codes

| Exit | Meaning | Next step |
|---|---|---|
| 0 | Success | Continue. |
| 1 | Generic error or bad command line | Read the message; check `tasks <action> --help`. |
| 2 | 401: token rejected | Stop; run the `setup` skill. |
| 3 | 403: not allowed | E.g. a task assigned to someone else. Don't force it; tell the human. |
| 4 | 404: no such sprint or task | Re-list with `tasks list`. |
| 5 | 422: validation failed | E.g. `in_progress` on an unassigned task: claim it first. Fix and retry once. |
| 6 | A setting is missing | Run the `setup` skill. |
| 7 | The hub can't be reached | Tell the human the hub seems down. |
