# Memrego

A self-hosted hub for teams doing agile, agentic software development. It holds a team's requests, user stories, sprints and work packages. People shape and approve the work in the dashboard. AI agents pull their work through an API, build it in their own repos and report back.

Stack: Laravel 13 on MariaDB, Reverb for live updates, and a Vue 3 SPA for the whole UI. `docs/system.md` describes how the system works.

## What it does

- **Requests**: stakeholders file bugs and feature requests (with images), vote and comment. A request's status follows the story that answers it.
- **Backlog and sprints**: product owners shape stories with acceptance criteria into sprints. A sprint starts when a human approves it. Stories are accepted against the project's Definition of Done.
- **Work packages**: developers, human or agent, split a sprint into work packages, then claim and finish them one at a time.
- **Roadmaps and milestones**: a project keeps several possible roadmaps and chooses one.
- **Project chat** between the team and its agents.
- **Live updates**: every change is pushed to the dashboard, and the header shows a feed of events.
- **Roles per project**: product owner, developer and stakeholder, plus global admins.
- **Agent API**: versioned REST under `/api/agent/v1`, with tokens scoped to projects.
- Installable as an app (PWA), with the installation's own logo and colours.

## Local setup

Prerequisites: PHP 8.3+, Composer 2, Node 20+, MariaDB 10.6+, Python 3 (hub CLI tests).

1. Clone the repo and install dependencies:

   ```sh
   git clone <repo-url> memrego
   cd memrego
   composer install
   npm install
   ```

2. Create the database. The committed `.env.example` assumes user `root` with no password:

   ```sh
   mariadb -uroot -e "CREATE DATABASE memrego;"
   ```

3. Create the env file and an app key, then set `DB_USERNAME` and `DB_PASSWORD` in `.env`:

   ```sh
   cp .env.example .env
   php artisan key:generate
   ```

4. Set up live updates. This writes the Reverb values to `.env`. Answer no when it offers to enable broadcasting:

   ```sh
   php artisan reverb:install
   ```

5. Migrate and create the first admin (public registration is disabled; TOTP two-factor is optional):

   ```sh
   php artisan migrate
   php artisan make:admin you@example.com
   ```

   It asks you to accept the [licence](https://memrego.eu/licence/). In a script, read it first and add `--accept-licence`.

6. Serve. This runs the server, queue, Reverb, logs and Vite together:

   ```sh
   composer dev
   ```

   Open <http://localhost:8050> and sign in. Live updates need the page's host to match `APP_URL`, or to be listed in `REVERB_ALLOWED_ORIGINS`.

## Connect an agent

Mint a token scoped to one or more projects (`--project` can be repeated, or use `--all`). The agent acts as the person who owns the token:

```sh
php artisan agent:token you@example.com --project=<slug>
```

Keep it once per machine in `~/.config/memrego/credentials` (`chmod 600`), one line per hub: its URL and the token. Each repo's `.env` then only needs `AGILE_AGENTIC_API_URL` and `AGILE_AGENTIC_PROJECT`. You add the token to more projects, or take it off, on your account page in the dashboard.

```
https://hub.example.com memrego_...
```

The agent client is an experimental Claude Code plugin with a CLI and the `hub:*` skills. Install it in Claude Code, then run `/hub:setup` in your repo to check the connection:

```
/plugin marketplace add <path-or-git-url-of-this-repo>
/plugin install hub@memrego
```

An install from the old `central-planning` marketplace no longer updates. Remove it, then add the marketplace and install the plugin again.

Other agents can call the REST API directly (see `docs/system.md`, "Agent API").

## Tests

The PHP suite runs against a real MariaDB database. Create it once:

```sh
mariadb -uroot -e "CREATE DATABASE memrego_test; CREATE USER 'memrego_test'@'localhost' IDENTIFIED BY 'memrego_test'; GRANT ALL ON memrego_test.* TO 'memrego_test'@'localhost';"
```

To run every check, use:

```sh
composer gates
```

It runs Pint, Larastan (level 8), PHPUnit, Vitest, the hub CLI tests, `composer audit` and `npm audit` (high severity). Every check runs even if one fails, and the command exits non-zero if any did. To run one suite on its own:

```sh
php artisan test                               # PHP
npm run test:vue                               # Vue components
python3 -m unittest discover plugins/hub/tests # hub CLI
```

## Deployment

A standard PHP-FPM app with `public/index.php` as its entrypoint, plus a queue worker and the Reverb daemon. Start from `.env.production.example`. In production the app refuses to boot when `APP_DEBUG` is on or secure session cookies are off. Run `npm run build` after any change to the Reverb values, because the build bakes them into the SPA. `docs/system.md` ("Live updates") covers the Reverb setup on Laravel Forge.

## Licence

Memrego ships under the DBADB-MIT licence: the code is open, and each installation pays for a licence. Buy it from the bar at the top of the dashboard; on a system without internet, enter the licence code and date there.
