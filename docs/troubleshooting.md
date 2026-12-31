---
title: Troubleshooting
---

# Troubleshooting

## `View [security-auth::livewire.*] not found`

This was a 0.x bug — the 4 Livewire components didn't have shipped views. Fixed in the v1.0 release. If you still see this, you're on a pre-1.0 build.

## `SQLSTATE[HY000]: General error: 1 no such table: users` when running migrations

The package's `add_two_factor_to_users_table` migration assumes a `users` table exists. Run Laravel's default migrations first. Long-term fix: tracked as [#7](https://github.com/ArtisanPack-UI/security-auth/issues/7) (add `Schema::hasTable()` guards).

## 2FA codes are always rejected

Common causes:

1. **The code comes from an authenticator app, or is a recovery code.** Neither is supported. Only codes sent by email work.
2. **The code is older than 10 minutes**, or a newer one was sent. Only the last code counts.
3. **Too many wrong codes.** After five wrong codes, every code is refused for 15 minutes.
4. **The session changed.** The code is stored in the session of the browser that asked for it.

## `pragmarx/google2fa-laravel` missing

If you see `Class 'PragmaRX\Google2FA\...' not found`, the dependency didn't install correctly. Run `composer require pragmarx/google2fa-laravel`, or re-run `composer install` after verifying your lockfile is current. Note: `composer install --no-dev` only skips `require-dev` packages; `pragmarx/google2fa-laravel` lives in `require`, so it should always be installed. If it's missing, suspect a stale lockfile, an interrupted install, or a platform constraint mismatch.

## Account stays locked after duration expires

`AccountLockoutManager::isUserLocked()` checks the lockout's `expires_at` against `now()`. If your server clock is wrong, locks don't expire as expected. Verify with `date` on the server.

For permanent lockouts, the lockout never expires automatically — unlock manually via `security:lockout unlock --user=...` or `$lockoutManager->unlockUser($user)`.

## Sessions are terminated unexpectedly

The package ends sessions only on routes with the `session.active` middleware. It signs a browser out when its recorded session was ended, is older than `advanced_sessions.timeouts.absolute_minutes` (8 hours), or was idle for longer than `idle_minutes` (30 minutes). Raise these if that is too short for your app.

If you call `validateSessionBindings()` yourself, a new address (mobile network, VPN) counts as a violation. Set `advanced_sessions.binding.ip_address` to `false` to allow it.

## Password policy rejects passwords that meet documented requirements

- `PasswordPolicy` always asks for 8 characters, mixed case, numbers and symbols. It ignores the `complexity` settings.
- `PasswordComplexity` and the `password.policy` middleware read `passwordSecurity.complexity`, which also limits repeated and sequential characters. Check that they match what you tell people.
- `NotCompromised` may flag a password that is complex enough but appeared in a breach.

Test each rule on its own to find the one that rejects.

## Step-up modal doesn't open

The modal listens for the `step-up-required` and `open-step-up` events. Version 1.0.1 and older listen only for `step-up-required`. From Alpine: `@click="$wire.dispatch('open-step-up')"`. From your JS: `Livewire.dispatch('open-step-up', { redirectUrl: '...' })`. Make sure the component is mounted on the page (`<livewire:step-up-authentication-modal />`).

## Tests fail with `no such table: users`

Add this to your test setup:

```php
beforeEach( function (): void {
    if ( ! Schema::hasTable( 'users' ) ) {
        Schema::create( 'users', function ( Blueprint $table ): void {
            $table->id();
            $table->string( 'name' );
            $table->string( 'email' )->unique();
            $table->timestamp( 'email_verified_at' )->nullable();
            $table->string( 'password' );
            $table->rememberToken();
            $table->timestamps();
        } );
    }

    $this->artisan( 'migrate' );
} );
```

The package's `tests/Feature/Livewire/ComponentRenderTest.php` uses this pattern — copy from there.

## Still stuck?

Open an issue at https://github.com/ArtisanPack-UI/security-auth/issues with:

- PHP and Laravel versions
- Which subsystem (2FA, password security, lockout, sessions, step-up)
- The exact error / behavior with a minimal reproduction
- Relevant config (with any secrets redacted)
