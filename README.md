# Central Planning

Backend hub for all Devilsberg activities — project registry, user stories, sprints, dashboards, and an authenticated API for agents. See `CLAUDE.md` for the wider picture.

Stack: Laravel (latest stable), MariaDB, Blade for public pages, Vue SPA for the dashboard, hosted on Laravel Forge.

## Local setup

Prerequisites: PHP 8.4+, Composer 2, Node 20+, MariaDB 10.6+.

1. Clone the repo and enter it:

   ```sh
   git clone <repo-url> central-planning
   cd central-planning
   ```

2. Install dependencies:

   ```sh
   composer install
   npm install
   ```

3. Create the local database (one time):

   ```sh
   mariadb -uroot -e "CREATE DATABASE central_planning;"
   ```

   Then create a user with access. The committed `.env.example` assumes a user named `root` with no password; adjust to taste.

4. Copy the env file and generate an app key:

   ```sh
   cp .env.example .env
   php artisan key:generate
   ```

   Edit `.env` so `DB_USERNAME` and `DB_PASSWORD` match your local MariaDB user.

5. Run migrations:

   ```sh
   php artisan migrate
   ```

6. Create the first admin user (no public registration):

   ```sh
   php artisan make:admin you@example.com
   ```

   You will be prompted for a password. On first login you'll be required to enrol a TOTP authenticator.

7. Serve:

   ```sh
   composer dev
   ```

   Runs the server, queue, logs and Vite in one terminal, split into sections (`php artisan dev`).

   Open <http://127.0.0.1:8000> — you'll be redirected to `/login`.

## Tests

```sh
php artisan test
```

Tests run against SQLite in-memory (configured in `phpunit.xml`), so MariaDB is not required for the suite.

## Deployment

Deployed via Laravel Forge to a VPS. `public/index.php` is the standard PHP-FPM entrypoint; no Forge-specific code is checked in.
