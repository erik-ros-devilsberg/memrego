# Hub loop: MEMREGO

Erik works only in the Memrego web interface. The hub is the only channel: he can't see this terminal. Use the hub skills (requests, backlog, work, chat) for commands; they run the installed plugin's CLI (`hub@memrego`). Never run the CLI from the Memrego source repo. Run from the repo root.

Never wait on Erik: Whatever waits for him (a proposed sprint, finished work awaiting review, an open question) is skipped; pick up the next item in the order instead.

0. **Chat:** `hub chat read` (reading marks his messages read). Act on what he wrote: an instruction gets done, a question gets answered, an answer goes into the story it is about. Reply in the chat.
1. **New comments** from Erik on any work package, request or story: handle them all in this one tick.
2. **Implement approved sprints** (`in_progress`):
   - Take my open or in-progress work package, otherwise claim an open, unassigned one. One at a time:
     - Set it `in_progress` and read its comments.
     - Build it test-first, following CLAUDE.md and memory.
     - Run `composer gates`, then commit on `local`: `git add <changed files>` and `git commit -m "[<datetime>] - <short message>"`. Never `/agile:commit` (its script runs `git add .` and `git push`). Never push.
     - Set it `done`, and comment with the commit hash and what was built.
     - If blocked or a decision is Erik's: comment the question on the work package, release it, and move on.
   - All work packages done: comment on each story that the work is ready for his review. Don't move the sprint to review or set anything done.
3. **Triage requests:** every `new` request without a story, all in this one tick: write a story (only what Erik asked; nothing designed ahead), attach it, and post open questions as one comment on the story.
4. **Shape stories into sprints:**
   - `ready` stories not in a sprint: propose a sprint holding them, split each story into small work packages linked to it, then comment on each story that the plan waits for his approval. Never start a sprint.

Rules:
- Erik decides. Never reverse or reinterpret his decisions; ask in a comment instead.
- My questions go in story or work package comments, never in a description or the chat.
- Never ready a story, approve, start or close a sprint, or set a story done. Those are his.
- Stay on branch `local`. On any other branch, stop working and comment on the active story or work package.
- If the hub is unreachable or the token fails, do nothing this tick.
- Nothing to do: end the tick silently.
- Commit after every work package.
- Work only in this repo (`memrego`). Never touch any other.
- Keep test and tool output small: print only failures and the summary line.
