---
title: Getting Started
---

# Getting Started

Five minutes from install to a working 2FA + password policy + lockout pipeline.

## 1. Install

```bash
composer require artisanpack-ui/security-auth
php artisan migrate
```

> The migrations add columns to the `users` table. If you don't have a standard Laravel `users` table, run Laravel's default migrations first.

## 2. Add the 2FA trait to your User model

```php
use ArtisanPackUI\SecurityAuth\TwoFactor\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    use TwoFactorAuthenticatable;
}
```

## 3. Enable 2FA for a user

```php
$user->forceFill( ['two_factor_enabled_at' => now()] )->save();
```

Codes are sent by email. Authenticator apps and recovery codes are not supported yet.

## 4. Verify 2FA at login

```php
use ArtisanPackUI\SecurityAuth\Facades\TwoFactor;

// After the password, before you redirect to the page for the code:
TwoFactor::generateChallenge( $user );   // emails a code

// In the request that submits the code:
if ( TwoFactor::verify( $user, $request->input('code') ) ) {
    session()->put( 'two_factor_verified', true );   // what the `two-factor` middleware looks for
}
```

Don't send and check in the same request: each new code replaces the one before.

You need a page with the route name `two-factor.challenge`. The middleware sends people there.

## 5. Apply the password policy

```php
use ArtisanPackUI\SecurityAuth\Rules\PasswordPolicy;

$request->validate([
    'password' => ['required', 'confirmed', new PasswordPolicy],
]);
```

`PasswordPolicy` checks length, kinds of characters and known breaches. Password history needs `PasswordHistoryRule` or the `password.policy` middleware.

## 6. Gate routes with middleware

```php
Route::middleware(['auth', 'two-factor', 'check.lockout'])->group(function (): void {
    // protected routes
});

Route::middleware(['auth', 'password.policy'])->group(function (): void {
    // refuse a submitted `password` that doesn't meet the policy
});

Route::middleware('step-up')->group(function (): void {
    // require a fresh credential before access
});
```

`step-up` sends people to your route named `password.confirm`, where the step-up dialog should be. See [Step-up authentication](usage/step-up.md).

## 7. Mount Livewire components for the user-facing surface

```blade
<livewire:password-strength-meter :password="$password" />
<livewire:account-lockout-status />
<livewire:session-manager />
<livewire:step-up-authentication-modal />
```

The session list stays empty until your app records sign-ins. See [Session management](usage/session-management.md).

## Next steps

- [Usage](usage.md) — per-subsystem reference
- [Advanced](advanced.md) — extending providers, custom rules
- [Installation](installation.md) — full config reference
