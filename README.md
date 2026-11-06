# Memrego

An open-source hub for teams doing agile, agentic software development. It is the source of truth for requests, user stories, sprints and tasks: people shape and approve the work in the dashboard, and AI agents pull it through an API, build it in their own repos and report back.

Stack: Laravel (latest stable), MariaDB, Reverb for live updates, and a Vue SPA for the whole UI. See `docs/system.md` for how the system works.

## Local setup

Prerequisites: PHP 8.4+, Composer 2, Node 20+, MariaDB 10.6+.

1. Clone the repo and enter it:

   ```sh
   git clone <repo-url> memrego
   cd memrego
   ```

2. Install dependencies:

   ```sh
   composer install
   npm install
   ```

3. Create the local database (one time):

   ```sh
   mariadb -uroot -e "CREATE DATABASE memrego;"
   ```

   Then create a user with access. The committed `.env.example` assumes a user named `root` with no password; adjust to taste.

4. Copy the env file and generate an app key:

   ```sh
   cp .env.example .env
   php artisan key:generate
   ```

   Edit `.env` so `DB_USERNAME` and `DB_PASSWORD` match your local MariaDB user.

5. Set up live updates:

   ```sh
   php artisan reverb:install
   ```

   This writes the Reverb values to `.env`. Answer no when it offers to enable broadcasting.

6. Run migrations:

   ```sh
   php artisan migrate
   ```

7. Create the first admin user (no public registration):

   ```sh
   php artisan make:admin you@example.com
   ```

   You will be prompted for a password. TOTP two-factor authentication is optional.

8. Serve:

   ```sh
   composer dev
   ```

   Runs the server, queue, logs and Vite in one terminal, split into sections (`php artisan dev`).

   Open <http://localhost:8050> and sign in.

## Connect an agent

Mint a token scoped to one or more projects. The agent acts as the person who owns the token:

```sh
php artisan agent:token you@example.com --project=<slug>
```

The agent client is an experimental Claude Code plugin. Install it in Claude Code, then run `/hub:setup` in your repo to check the connection:

```
/plugin marketplace add <path-or-git-url-of-this-repo>
/plugin install hub@memrego
```

Other agents can call the REST API directly (see `docs/system.md`).

## Tests

The PHP suite runs against a real MariaDB database, so create it once:

```sh
mariadb -uroot -e "CREATE DATABASE central_planning_test; CREATE USER 'central_planning_test'@'localhost' IDENTIFIED BY 'central_planning_test'; GRANT ALL ON central_planning_test.* TO 'central_planning_test'@'localhost';"
```

Then run:

```sh
php artisan test                               # PHP
npm run test:vue                               # Vue components
python3 -m unittest discover plugins/hub/tests # hub CLI
vendor/bin/phpstan analyse                     # Larastan
```

## Gates

```sh
composer gates
```

Runs Pint, Larastan, all three test suites and `composer audit`. It runs every check even if one fails, then exits non-zero if any did.

## Deployment

A standard PHP-FPM app with `public/index.php` as its entrypoint, plus a queue worker and the Reverb daemon. No host-specific code is checked in. `docs/system.md` ("Live updates") covers the Reverb setup on Laravel Forge.
