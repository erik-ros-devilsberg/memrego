---
story: Laravel project bootstrap
created: 2026-05-22
---

## Description

Stand up the Laravel application that will become the Devilsberg central planning hub. This is foundational — every other story depends on it. The app must be configured for MariaDB, deployable to Laravel Forge, and structured so a public Blade shell and a Vue SPA mount point can coexist.

We are using the latest stable Laravel release with MariaDB. No Redis — the database driver is used for queue, cache, and session when needed. The repository is `../central-planning/`; the public marketing site stays in `../devilsberg.com/` and is not touched.

## Acceptance Criteria

- A fresh Laravel application is installed at the repo root with composer dependencies committed via `composer.lock`.
- `.env.example` is present and configured for MariaDB (`DB_CONNECTION=mariadb`); secrets are not committed.
- `php artisan migrate` runs cleanly against a local MariaDB instance with the default migrations.
- A `/` route renders a placeholder Blade view (e.g. "Devilsberg Central Planning — login required") that proves Blade is wired.
- A `README.md` documents local setup (clone, composer install, npm install, .env, migrate, serve).
- The repo includes a `.gitignore` covering `vendor/`, `node_modules/`, `.env`, `storage/`, and build artifacts.
- The CLAUDE.md "Commands" section is filled in with the working `php artisan serve`, `npm run dev`, and migration commands.
- A Forge-deployable structure is in place (no Forge-specific code, but `public/index.php` works and the app boots in a standard PHP-FPM setup).
