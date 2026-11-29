---
name: commit
description: Commit all work in this repo - bump version.json, stage everything and commit as "[UTC timestamp] - <message>", the message defaulting to the running sprint's slug. Never pushes. Use when the human asks to commit.
user-invocable: true
allowed-tools:
  - Bash
---

# Commit

Commit everything in the repository as `[YYYY-MM-DD HH:MM:SS] - <message>` (UTC). When the repository
has a `version.json` at its root, its version becomes `X.Y.Z.<UTC yyyymmddhhmmss>` first and goes into
the same commit. Never pushes, and the message has no trailers (no Co-Authored-By).

Commit only when the human asks.

## Input

The human may give a message:

```
/hub:commit fix-story-buttons
```

## Step 1: the message

With a message given, use it as is. Without one, use the slug of the running sprint: the one sprint
whose status is `in_progress`, or waiting for review. The slug is the whole message, no summary of the
changes.

```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" sprints list
```

Nothing running, more than one sprint, or the hub call fails: ask the human for the message.

| Exit | Meaning | Next step |
|---|---|---|
| 0 | Success | Take the slug. |
| 1 | Generic error or bad command line | Ask the human for the message. |
| 2 | 401: token rejected | Ask the human for the message; the `setup` skill checks the token. |
| 3 | 403: not allowed | Ask the human for the message. |
| 4 | 404: no such project | Ask the human for the message; check `AGILE_AGENTIC_PROJECT`. |
| 5 | 422: validation failed | Ask the human for the message. |
| 6 | A setting is missing | Ask the human for the message; the `setup` skill names it. |
| 7 | The hub can't be reached | Ask the human for the message. |

## Step 2: commit

From anywhere in the repository:

```
python3 "${CLAUDE_PLUGIN_ROOT}/bin/commit" "<message>"
```

It prints the branch, the commit subject, the number of files and the new version. Never pushes.

- **Exit 1**: no message, or not inside a git repository. Nothing changed.
- **Exit 2**: staging failed. `version.json` may already be bumped; report it.
- **Exit 3**: the commit failed (a hook refused it, or nothing to commit). Report git's message.

## Step 3: report

Tell the human the branch, the commit subject, the number of files, the new version (when bumped),
and that nothing was pushed.
