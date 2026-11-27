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
- `AGILE_AGENTIC_ACCESS_TOKEN`: an agent token, minted by a human in the hub dashboard (project → agent tokens)
- `AGILE_AGENTIC_PROJECT`: the project slug this repo works on

**Never print, read out or log the token.** Check names only.

## Steps

1. **Variables set?** For each of the three names, check it is set without showing the value:
   ```bash
   grep -o '^AGILE_AGENTIC_[A-Z_]*=.' .env
   ```
   A name missing from that output (and from the environment) is not set.

2. **`.env` gitignored?**
   ```bash
   git check-ignore -q .env && echo ignored || echo NOT IGNORED
   ```
   If not ignored, stop and tell the human: the token would be committed.

3. **Token valid, and which projects it reaches?**
   ```
   python3 "${CLAUDE_PLUGIN_ROOT}/bin/hub" whoami
   ```
   `projects` lists the slugs of the projects the token reaches; `name` is the human the agent acts as.

4. **Project in scope?** `AGILE_AGENTIC_PROJECT` must be in `projects`. If not, the token was minted for
   another project (the human mints a new one for this project), or the project was renamed (fix the slug).

5. **Role on the project?** To be assigned work packages, the human the token acts as needs a
   `developer` or `product-owner` role on the project. That goes for an admin too: admin rights do
   not make you assignable. Without one, claiming work fails with 422 ("Only a developer or
   product-owner of this project can be assigned"); the fix is a role in the dashboard's project
   members. `whoami` does not show roles, so mention this when claiming fails.

6. **Plugin up to date?** When the server ships a newer plugin, every command warns on stderr
   ("hub plugin X is older than the server's Y") and names the update command. The command still ran,
   but an outdated plugin may call paths the API no longer has (404s). Tell the human to update.

7. **Report** one line per check: OK, or what's wrong and the fix.

## Exit codes

| Exit | Meaning | Next step |
|---|---|---|
| 0 | Success | Continue. |
| 1 | Generic error or bad command line | Read the message; check the command against `--help`. |
| 2 | 401: token missing, wrong or revoked | The human mints a new token and updates `.env`. |
| 3 | 403: project not in the token's scope | Check `AGILE_AGENTIC_PROJECT` against `projects`. |
| 4 | 404: not found | The project slug is wrong, or its owner can't see the project. |
| 5 | 422: validation failed | Not expected for `whoami`; read the field errors. |
| 6 | A setting is missing | The message names the variable; the human sets it. |
| 7 | The hub can't be reached | Is the hub running at `AGILE_AGENTIC_API_URL`? |
