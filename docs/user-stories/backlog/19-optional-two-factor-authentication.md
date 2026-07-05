---
story: Optional Two-Factor Authentication (TOTP + Email)
created: 2026-07-05
---

## Description

Today 2FA (TOTP) is mandatory: the `EnsureTwoFactorConfirmed` middleware guards
the dashboard and redirects any user without `two_factor_confirmed_at` to the
setup flow, so a freshly created admin cannot reach the app until they enroll.
This is too heavy-handed for a small internal hub — and the enrollment flow is
partly broken today, which can lock users out entirely.

Two concrete defects in the current flow:

- The setup page copy says "Scan the QR code" but **no QR image is rendered** —
  `two-factor-setup.blade.php` only prints the raw `otpauth://` URL and the
  secret as text, forcing users to hand-copy a string into an app.
- There are **no routes to disable 2FA or regenerate recovery codes**. A user
  who loses their authenticator and burns their recovery codes must be recovered
  by manual `tinker`/DB surgery.

Relax 2FA to an opt-in feature, fix the enrollment flow, and offer **two
second-factor methods** so we don't assume every user runs an authenticator app:

- **TOTP** (authenticator app) — strongest, offline, but assumes an app + phone.
- **Email OTP** — a one-time code sent to the user's email at login. Weaker than
  TOTP (only as strong as the mailbox), but far friendlier and still better than
  no second factor. Requires a working mailer (Forge SMTP).

Either method is optional and user-selectable; password-only login remains valid
for users who enable neither.

## Acceptance Criteria

### Make it optional

- A user with no 2FA enrolled can log in and reach `/dashboard` without being
  forced through the setup flow (mandatory-enrollment redirect removed).
- The 2FA management/setup page remains reachable so a user can voluntarily
  enable a method (e.g. from account settings or a direct link).
- Existing enrolled users are unaffected — no forced re-enrollment, no loss of
  their confirmed status.
- Agent (Sanctum token) auth is unchanged — it never touched this flow.

### Fix the TOTP flow

- The setup page renders a **scannable QR code** (inline SVG/data-URI, no
  external requests) for the `otpauth://` URL, with the secret still shown as a
  manual fallback.
- A user who has enrolled and confirmed TOTP is prompted for their code (or a
  recovery code) at login — enabling it must actually protect the account.
- Enrolling shows the 8 recovery codes; a route exists to **regenerate** them.
- A route exists to **disable** TOTP, returning the account to password-only
  (or its other configured method).

### Add email-based 2FA

- A user can choose **email OTP** as their second factor instead of TOTP.
- When enabled, login sends a one-time code to the user's email; the user must
  enter it to complete authentication.
- Codes are single-use, time-limited (short expiry), and rate-limited to prevent
  abuse/spam.
- A user can disable email 2FA, returning to password-only login.
- If mail delivery fails, the failure is surfaced to the user (not a silent
  lockout), and recovery codes remain a valid fallback.

### General

- A user has **exactly one** active second-factor method at a time. Choosing a
  new method replaces the previous one. (Switching between methods without
  disabling first is deferred to a later story — out of scope here.)
- Copy on every 2FA screen matches what is actually rendered (no "scan the QR
  code" without a QR).

## Notes

- This is POC-stage work — keep the implementation minimal. A seamless
  method-switch UX is explicitly a later concern, not part of this story.
