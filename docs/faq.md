---
title: FAQ
---

# FAQ

## Does this package require `artisanpack-ui/security`?

No. Security Auth is standalone — only `artisanpack-ui/core` and `pragmarx/google2fa-laravel` get pulled in beyond standard Laravel.

## Can I use TOTP without sending email?

Not with what the package ships. Email is the only provider. You can write a [provider of your own](advanced/custom-2fa-providers.md) that checks authenticator codes.

## Does `NotCompromised` send my users' passwords to HaveIBeenPwned?

No — it uses k-anonymity. Only the first 5 chars of the SHA-1 hash leave your server; HIBP returns all hashes starting with that prefix, and your server scans the response locally. The plaintext password never crosses the network.

## What's the behavior when the HIBP API is unreachable?

The shipped service fails open — returns 0 (not compromised) and logs a warning. A person sees no difference between "not found" and "not checked". This avoids blocking password sets during transient outages. To fail closed instead, write a [breach checker](advanced/custom-breach-checker.md) that throws when the source can't be reached.

## Can I use this with Laravel Sanctum / Passport?

Yes. The 2FA flow assumes a session for the challenge UX, but once verified the user's tokens work as normal. For pure API auth (no session), implement 2FA at the token-issue step rather than per-request.

## What happens to active sessions when an account is locked?

They stay signed in, except on routes with the `check.lockout` middleware. For a temporary or permanent lock, it signs the person out on their next request. For a soft lock, it only refuses the request, and the person stays signed in. A locked address is refused too, but that doesn't sign anyone out. If the address and the account are both locked, the address is checked first, so the person stays signed in until the address lock ends.

## Does account lockout protect against credential stuffing across many accounts?

Only in part. Call `recordFailedAttempt()` a second time without a user to count tries per address, which catches one address that tries many usernames. Guesses spread over many addresses are not caught, because tries are counted per person and address together. For more sophisticated patterns (rotating IPs, distributed attacks), pair with `artisanpack-ui/security-analytics`'s `CredentialStuffingDetector`.

## Can I use the package without Livewire?

Yes. The 4 Livewire components are optional — the service surface (services, traits, rules, middleware, commands, events) works without Livewire installed. Build your own UI on top of the same APIs.

## How do I migrate users from a different 2FA package?

Two scenarios:

- **From Laravel Fortify.** Keep using Fortify's own challenge. This package can't check authenticator codes or recovery codes. Both packages also add columns with the same names (`two_factor_secret`, `two_factor_recovery_codes`), so the migrations clash.
- **From a custom implementation.** First let your app send a code after the password and check it, as in [Two-factor authentication](usage/two-factor.md). Nothing is sent by itself. Then set `two_factor_enabled_at` for the people who had 2FA on. They get their codes by email from then on.

## Why do the migrations require an existing `users` table?

The `add_two_factor_to_users_table` migration uses `Schema::table('users', ...)` which assumes the table exists. Run Laravel's default migrations first. For long-term safety, the migration should add a `Schema::hasTable('users')` guard — tracked as issue [#7](https://github.com/ArtisanPack-UI/security-auth/issues/7).

## How long should I set `timeout_minutes` for step-up?

Depends on the operation's sensitivity:
- 5 minutes — destructive actions (delete account, change email, view API tokens)
- 15 minutes — moderately sensitive (change payment method, export data)
- 60 minutes — light sensitivity (rename account, change profile photo)

There's no universal answer — match the friction tolerance of your users against the threat model of the action.
