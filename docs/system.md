# System Documentation

This file is maintained by `/agile:wrap-sprint`. Each section describes one completed sprint — what was built, why, and key decisions made. Read this to understand the system without reading all the code.

## Laravel Bootstrap (2026-05-22)

Stood up the Laravel application at the repo root. This is the foundation every later story builds on.

**What was built**

- A fresh latest-stable Laravel app, installed via `composer create-project` and merged into the repo root alongside the existing `CLAUDE.md`, `docs/`, and `.claude/`.
- `.env.example` configured for MariaDB (`DB_CONNECTION=mariadb`, db `central_planning`).
- `routes/web.php` serves `GET /` from `resources/views/placeholder.blade.php`, a minimal HTML shell containing the text "Devilsberg Central Planning" and "login required".
- `tests/Feature/HomePageTest.php` asserts the placeholder route returns 200 and renders the placeholder text. The PHPUnit suite uses SQLite in-memory (default Laravel `phpunit.xml`) so the suite does not require MariaDB.
- `README.md` documents local setup (composer install, npm install, create DB, copy env, generate key, migrate, serve).
- `CLAUDE.md` "Commands" section lists the working dev commands.

**Key decisions**

- Tests run on SQLite in-memory; only local dev and production hit MariaDB. This keeps the test suite hermetic and cheap to run in CI.
- The Blade view is intentionally a stand-alone HTML file with no layout, no CSS, no Vue mount. Auth, the Blade public shell, and the Vue dashboard get layered on in later sprints.
- No Tailwind: the welcome view's default Tailwind dependency is bypassed by serving the new `placeholder` view instead. The CSS strategy (BEM adapted from `../devilsberg.com`) lands when the public shell story lands.


