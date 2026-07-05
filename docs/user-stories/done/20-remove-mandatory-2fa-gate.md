---
story: Remove Mandatory 2FA Gate (POC unblock)
created: 2026-07-05
---

## Description

At POC stage, mandatory 2FA is a distraction and an active liability: the
`EnsureTwoFactorConfirmed` middleware forces every logged-in user through an
enrollment flow that is currently broken (no QR is rendered), so freshly created
admins can get locked out of the dashboard.

This story does the minimum to unblock logins now. It does **not** fix or
redesign 2FA — that is the larger, deferred story 19
([[19-optional-two-factor-authentication]]). Here we only stop forcing
enrollment.

## Acceptance Criteria

- The `EnsureTwoFactorConfirmed` gate no longer blocks the dashboard — a user
  with no 2FA enrolled can log in and reach `/dashboard`.
- Users who have already enrolled and confirmed 2FA are unaffected.
- No 2FA setup/challenge code is deleted — the routes and controllers stay in
  place for story 19 to build on; only the mandatory redirect is removed.
- Agent (Sanctum token) auth is unchanged.

## Notes

- Deliberately minimal. Full optional-2FA + QR fix + email OTP is story 19,
  parked until after POC.
