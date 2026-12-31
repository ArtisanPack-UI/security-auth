# ArtisanPack UI — Security Auth Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.2] - 2026-12-31

### Upgrade notes

Several settings and checks never worked and start working with this release. Look at these before you update:

- **Step-up confirmations run out.** On Carbon 3 one confirmation lasted for the whole session. People are now asked again after `step_up_authentication.timeout_minutes` (15 by default).
- **`true` and `false` in the lockout config count.** With the shipped config, permanent lockout was on although it says `false`. Existing permanent locks stay; find them with `security:lockout list` and end them with `security:lockout unlock`. If you want permanent lockout, turn it on.
- **A locked person no longer locks everyone at the same address.** To lock addresses too, also call `recordFailedAttempt()` without a user.
- **Soft locks answer with status 423 on pages.** The old code meant to redirect, but failed with a 500 error.
- **Ending a session still doesn't sign the browser out by itself.** The documentation said it did. Add the new `session.active` middleware to your routes, and record sign-ins; see `docs/usage/session-management.md`. Check the session timeouts first, because the middleware applies them.
- **The documentation described features that don't exist**, such as authenticator apps, recovery codes and many config keys. It now describes what the package does. If your config has keys from the old documentation, they have no effect.

### Security

- Step-up confirmations run out.
- The step-up dialog stops after five wrong tries in 15 minutes.
- The step-up dialog no longer redirects to other sites through addresses such as `/\evil.example`, and checks the address again after the confirmation.
- `SessionManager` ends only a person's own sessions. The ID of a session was enough to end someone else's.

### Added

- `session.active` middleware, which signs a browser out when its recorded session was ended or ran out. Opt-in. Browsers without a recorded session are let through.
- The step-up dialog can send a two-factor code through the default provider. The method was offered, but always refused.
- `StepUpAuthentication::isFresh()`.
- The step-up dialog also opens on `open-step-up`, the event name from the documentation.
- `security-auth-views` publish tag, which the documentation already named.

### Changed

- `security:lockout unlock` ends all active locks of a person or address, and says when there were none.
- `security:lockout --user` looks for an email address or an ID, depending on whether the value has an `@`.
- `account_lockout.enabled` set to `false` also stops new locks.

### Fixed

- The switches `triggers.*`, `permanent_lockout`, `soft_lockout`, `lockout_duration.progressive`, `whitelist` and `binding.*` work as plain values. The array forms work as before.
- Requests from locked people and addresses no longer fail with a 500 error, and a page is never redirected to itself.
- `security:lockout lock` works for people and with `--permanent`.
- `security:lockout unlock` reports a failure when an observer in the app cancels it, and `--all` no longer skips locks when there are more than 1,000.
- `rotateSession()` no longer loses the current session when two requests overlap.
- `clearFailedAttempts()` also clears the `login` trigger that the documentation used.
- `SessionManager` lists sessions without a `userSessions()` method on the user model, recognises the current session, names browser and system, and can end all other sessions.
- `AccountLockoutStatus` shows when a lock ends, how long it lasted, and whether it is active.
- `PasswordStrengthMeter` updates when the form's password changes on Livewire 3, has colours, leaves out requirements that are turned off, and counts characters instead of bytes.

## [1.0.1] - 2026-06-14

### Changed

- Widened `illuminate/support` constraint to accept Laravel 13 (`^10.0|^11.0|^12.0|^13.0`).
- Widened `pragmarx/google2fa-laravel` constraint to accept v3 (`^2.3|^3.0`), which is the Laravel-13-compatible line. The package's only consumer (`TwoFactorAuthenticatable::generateTwoFactorSecret`) calls `PragmaRX\Google2FA\Google2FA::generateSecretKey()` on the underlying `pragmarx/google2fa` core library, whose API is unchanged across the v2→v3 wrapper bump.
- `SecurityAuth::version()` now reports `1.0.1` (was a stale `0.1.0` placeholder).
- Installation requirements docs updated to list Laravel 13 and the widened google2fa-laravel constraint.

## [1.0.0] - 2026-05-18

### Added

- Initial release of the standalone Security Auth package, extracted from `artisanpack-ui/security` 1.x as part of the Security 2.0 package split.
- **Two-factor authentication**: `TwoFactor` Facade, `TwoFactorManager`, `EmailProvider` (default), `TwoFactorAuthenticatable` trait for User models, `TwoFactorCodeMailable` for email delivery.
- **Password security**: `PasswordSecurityService` (308 lines) for complexity validation, history enforcement, HaveIBeenPwned breach checks, and expiration tracking. Backed by `HaveIBeenPwnedService` (136 lines) for the breach lookups.
- **Validation rules**: `PasswordComplexity`, `NotCompromised`, `PasswordHistoryRule`, `PasswordPolicy` (composite).
- **Account lockout**: `AccountLockoutManager` (432 lines) supporting user-level and IP-level lockouts with configurable durations, failed-attempt tracking, and historical lockout audit.
- **Advanced session management**: `AdvancedSessionManager` (415 lines) for session bindings (IP + UA), session rotation, concurrent session limits, and programmatic termination.
- **Middleware aliases**: `two-factor`, `password.policy`, `check.lockout`, `step-up`.
- **Livewire components** (4): `PasswordStrengthMeter`, `AccountLockoutStatus`, `SessionManager`, `StepUpAuthenticationModal` — all with shipped Blade views in plain HTML + Tailwind.
- **Eloquent models** (3): `AccountLockout`, `PasswordHistory`, `UserSession`.
- **Migrations** (3 groups): adds `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_enabled_at` columns to `users`; password history table + extra password security columns on `users`; user sessions + account lockouts tables.
- **Artisan command**: `security:lockout` for managing lockouts (list / lock / unlock / clear).
- **Event**: `AccountLocked`.
- **Service contracts**: `AccountLockoutInterface`, `SessionSecurityInterface`, `PasswordSecurityServiceInterface`, `BreachCheckerInterface`, `AuthEventLoggerInterface` for swapping implementations.

### Fixed

- Wrote the 4 missing Livewire Blade views (`password-strength-meter`, `account-lockout-status`, `session-manager`, `step-up-authentication-modal`) — without them every Livewire render threw `View not found` in production.
- Added view-render smoke tests for each Livewire component to prevent regression.
- Author email normalized to `support@artisanpackui.dev`.
- License switched from GPL-3.0-or-later to MIT to match the rest of the ecosystem.

### Removed

- This package contains the auth security content previously bundled in `artisanpack-ui/security` 1.x. See the [`artisanpack-ui/security` UPGRADE guide](https://github.com/ArtisanPack-UI/security/blob/main/UPGRADE.md) for migration instructions from 1.x.
