---
name: setup
description: Check that this repo can talk to the Memrego hub - config variables set, .env gitignored, token valid and scoped to the project. Use before the first hub call in a repo, or when a hub command fails with exit code 2, 3 or 6.
user-invocable: true
allowed-tools:
  - Bash
  - Read
---

# Hub setup check

Check-only: **the human sets the config, this skill never writes it.** Report exactly what is
missing or wrong, and how to fix it.

The hub CLI reads three settings, from the environment first, then from `.env` in the working
directory (run it from the repo root):

- `AGILE_AGENTIC_API_URL`: the hub's base URL, e.g. `https://hub.example.com`; plain `http` only for localhost
- `AGILE_AGENTIC_PROJECT`: the project slug this repo works on
- `AGILE_AGENTIC_ACCESS_TOKEN`: an agent token, minted by a human in the hub dashboard (project settings →
  Agent tokens). Best left out of the repo: without it the CLI takes the user's token for this hub from
  `~/.config/memrego/credentials` (or under `$XDG_CONFIG_HOME`), one line per hub, its URL and the token:
  ```
  https://hub.example.com memrego_...
  ```
  One token can be on several projects; its owner sets which on the dashboard's account page.

**Never print, read out or log the token.** Check names only.

## Steps

1. **Variables set?** The URL and the project always; the token here or in the user's file (step 2). Check
   without showing a value:
   ```bash
   grep -o '^AGILE_AGENTIC_[A-Z_]*=.' .env
   ```
   A name missing from that output (and from the environment) is not set.

2. **The user's token file?** Needed when the token is not set in step 1. Check that it exists, is readable by
   its owner only (`600`), and has a line for this hub; this prints the mode and the hubs' URLs, never a token:
   ```bash
   f="${XDG_CONFIG_HOME:-$HOME/.config}/memrego/credentials"
   python3 -c 'import os,sys; print(oct(os.stat(sys.argv[1]).st_mode & 0o777)[2:]); [print(l.split()[0]) for l in open(sys.argv[1]) if len(l.split()) == 2 and l.split()[0].startswith("http")]' "$f"
   ```
   Any mode but `600`: the human runs `chmod 600` on it.

3. **`.env` gitignored?**
   ```bash
   git check-ignore -q .env && echo ignored || echo NOT IGNORED
   ```
   If not ignored, stop and tell the human: the token would be committed.

4. **Token valid, and which projects it reaches?**
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" whoami
   ```
   `projects` lists the slugs of the projects the token reaches; `name` is the human the agent acts as.

5. **Project in scope?** `AGILE_AGENTIC_PROJECT` must be in `projects`. If not, the token is not on this
   project (its owner adds the project on the dashboard's account page), or the project was renamed (fix the slug).

6. **Role on the project?** To be assigned work packages, the human the token acts as needs a
   `developer` or `product-owner` role on the project. That goes for an admin too: admin rights do
   not make you assignable. Without one, claiming work fails with 422 ("Only a developer or
   product-owner of this project can be assigned"); the fix is a role in the dashboard's project
   members. `whoami` does not show roles, so mention this when claiming fails.

7. **Plugin up to date?** When the server ships a newer plugin, every command warns on stderr
   ("hub plugin X is older than the server's Y") and names the update command. The command still ran,
   but an outdated plugin may call paths the API no longer has (404s). Tell the human to update.

8. **Report** one line per check: OK, or what's wrong and the fix.

## Exit codes

| Exit | Meaning | Next step |
|---|---|---|
| 0 | Success | Continue. |
| 1 | Generic error or bad command line | Read the message; check the command against `--help`. |
| 2 | 401: token missing, wrong or revoked | The human mints a new token and updates the token file (or `.env`). |
| 3 | 403: project not in the token's scope | Check `AGILE_AGENTIC_PROJECT` against `projects`; the owner adds the project on the account page. |
| 4 | 404: not found | The project slug is wrong, or its owner can't see the project. |
| 5 | 422: validation failed | Not expected for `whoami`; read the field errors. |
| 6 | A setting is missing | The message names the variable or the file; the human sets it. |
| 7 | The hub can't be reached | Is the hub running at `AGILE_AGENTIC_API_URL`? |
