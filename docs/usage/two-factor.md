---
title: Two-Factor Authentication
---

# Two-Factor Authentication

`TwoFactorManager` (resolved via the `TwoFactor` Facade) sends a six-digit code by email and checks it.

> **Note:** Authenticator apps (TOTP) and recovery codes are not supported yet. The trait can generate a secret and recovery codes, but nothing accepts them. Don't show them to people. You can add an authenticator check with a [provider of your own](../advanced/custom-2fa-providers.md).

## Enable on a User model

```php
use ArtisanPackUI\SecurityAuth\TwoFactor\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    use TwoFactorAuthenticatable;
}
```

The migration adds `two_factor_secret`, `two_factor_recovery_codes` and `two_factor_enabled_at`. A person has two-factor on when `two_factor_enabled_at` is set:

```php
$user->forceFill( ['two_factor_enabled_at' => now()] )->save();

$user->hasTwoFactorEnabled();   // true
```

## Sending a code

```php
use ArtisanPackUI\SecurityAuth\Facades\TwoFactor;

TwoFactor::generateChallenge( $user );
```

The code is stored in the current session and works for 10 minutes. A person can ask for three codes in 15 minutes; after that the method throws an exception, so catch it.

## Verifying

```php
if ( TwoFactor::verify( $user, $request->input('code') ) ) {
    session()->regenerate();
    session()->put( 'two_factor_verified', true );
}
```

`two_factor_verified` is the key that the `two-factor` middleware looks for (`TwoFactorMiddleware::SESSION_KEY`). After five wrong codes, `verify()` refuses every code for 15 minutes.

## Using a specific provider for one call

```php
TwoFactor::provider( 'sms' )->verify( $user, $code );
```

The name has to exist under `two_factor.providers` in the config.

## Disabling 2FA

```php
$user->forceFill( [
    'two_factor_secret'         => null,
    'two_factor_recovery_codes' => null,
    'two_factor_enabled_at'     => null,
] )->save();
```

Ask for the password first, for example with [step-up authentication](step-up.md).
