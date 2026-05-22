---
story: User authentication with 2FA
created: 2026-05-22
---

## Description

Humans log into the hub with email and password, then verify a TOTP second factor. The hub holds sensitive cross-project information, so 2FA is mandatory — there is no "skip 2FA" path. There is no public-facing dashboard, so unauthenticated visitors only see the login page.

Erik will be the first user. Other users (team members, clients) will be added later, but the auth layer must support that from day one.

## Acceptance Criteria

- A user can register an initial admin account from the CLI (e.g. an `artisan make:admin` command or a seeder) — public registration is NOT enabled.
- A user can log in at `/login` with email + password using server-rendered Blade.
- After a successful password check, the user is required to set up TOTP 2FA on first login (QR code + recovery codes).
- On every subsequent login, the user must enter a valid TOTP code before reaching the dashboard.
- Failed password attempts are rate-limited (Laravel's built-in throttle is acceptable).
- Recovery codes can be used once each to bypass TOTP if a device is lost.
- Logging out invalidates the session.
- All routes other than `/login`, `/logout`, and the TOTP challenge redirect unauthenticated users to `/login`.
- Tests cover: successful login flow, wrong password, missing/invalid TOTP, recovery code usage, logout.
