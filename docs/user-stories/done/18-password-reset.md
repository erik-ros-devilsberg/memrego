---
story: Password reset
created: 2026-07-03
---

## Description

Humans log in with email/password + 2FA, but there is no way to recover a forgotten password. Today a locked-out user needs Erik to reset it manually via tinker/CLI. This story adds the standard self-service reset flow.

Fortify already ships the backend for this — it is simply not enabled, and there are no views. This story turns the feature on and provides the two pages plus the email, styled to match the existing auth screens.

Scope is **human, password-based users only**. Agent users have no password (nullable) and authenticate via token — the reset flow must not apply to them and must not leak whether an address belongs to an agent.

## Acceptance Criteria

- `Features::resetPasswords()` is enabled in `config/fortify.php`, exposing Fortify's `password.request`, `password.email`, `password.reset`, and `password.update` routes.
- A **forgot-password** page (`resources/views/auth/forgot-password.blade.php`): email field → submits to request a reset link. Shows a generic confirmation ("if an account exists, a link has been sent") that does **not** reveal whether the address exists.
- A **reset-password** page (`resources/views/auth/reset-password.blade.php`): token + email (hidden/prefilled) + new password + confirmation → submits to set the new password.
- Both pages use `auth/layout.blade.php` and match the BEM styling of the existing `login.blade.php`. A "Forgot password?" link is added to the login page.
- The reset link email is sent via the configured mailer (`MAIL_*`), with a link to the reset page carrying the signed token. Wording is plain and on-brand.
- **2FA is preserved**: resetting a password does not bypass or disable two-factor. After a successful reset, the next login still hits the 2FA challenge for users who have it enabled.
- **Agent safety**: requesting a reset for an agent's email (no password) is handled gracefully — same generic confirmation, no email sent, no error that reveals the account is an agent.
- Fortify's default throttling on the request-link endpoint is left in place (or configured) so the form can't be used to enumerate or spam addresses.
- Tests cover: requesting a link for a valid human email queues the reset notification; an unknown email returns the same generic response and sends nothing; a valid token + email sets the new password and lets the user authenticate; an expired/invalid token is rejected; an agent email triggers no reset email.

## Notes

- Public registration stays disabled — this story only adds *recovery* for existing accounts, not signup.
- Confirm the mailer is configured in the target environment (`MAIL_MAILER`, from-address) before this ships, or reset emails will silently fail.
