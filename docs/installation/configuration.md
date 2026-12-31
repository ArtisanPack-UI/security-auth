---
title: Configuration
---

# Configuration

Publish the shipped config:

```bash
php artisan vendor:publish --tag=security-auth-config
```

It lives at `config/artisanpack/security-auth.php`. Read values with `config('artisanpack.security-auth.…')`.

## `two_factor`

```php
'two_factor' => [
    'default'   => env( 'TWO_FACTOR_PROVIDER', 'email' ),
    'providers' => [
        'email' => ['driver' => EmailProvider::class],
    ],
],
```

Email is the only provider that ships. Add your own under `providers`; see [Custom 2FA providers](../advanced/custom-2fa-providers.md). A code works for 10 minutes; that is not a setting.

## `routes`

`routes.verify` is the name of the route where people enter their two-factor code. The default is `two-factor.challenge`. Your app has to define it.

## `passwordSecurity`

| Setting | Default | What it does |
|---|---|---|
| `enabled` | `true` | Turns the `password.policy` middleware on |
| `complexity.*` | 8 to 128 characters, all four kinds | Read by `PasswordComplexity`, the middleware and the strength meter. Not read by `PasswordPolicy` |
| `history.enabled`, `history.count` | `true`, `5` | How many old passwords are refused |
| `expiration.enabled` | `false` | Turns `isExpired()` on. Nothing asks for a new password by itself |
| `breachChecking.enabled`, `blockCompromised` | `true` | Look passwords up at HaveIBeenPwned |
| `breachChecking.apiTimeout`, `cacheResults`, `cacheTtl` | `5`, `true`, `86400` | Seconds to wait, and how long answers are kept |

These settings are in the file but have no effect yet: `complexity.disallowCommonPasswords`, `expiration.days`, `expiration.warningDays`, `expiration.graceLogins`, `expiration.exemptRoles`, `breachChecking.onRegistration`, `onPasswordChange`, `onLogin`, `strengthMeter.*`, and all of `logging` except `failedValidations`. `history.minDaysBetweenChanges` works only with a `canChangePassword()` method on your user model.

## `account_lockout`

```php
'account_lockout' => [
    'enabled'           => env( 'SECURITY_AUTH_LOCKOUT_ENABLED', true ),
    'soft_lockout'      => true,
    'permanent_lockout' => false,
    'whitelist'         => [],

    'triggers' => [
        'failed_login'        => true,
        'suspicious_activity' => true,
        'manual'              => true,
    ],

    'lockout_duration' => [
        'initial_minutes' => 5,
        'progressive'     => true,
    ],
],
```

Each switch is either `true` / `false`, or an array for more control:

```php
'permanent_lockout' => ['enabled' => true, 'after_temporary_count' => 5],
'whitelist'         => ['ips' => ['198.51.100.7'], 'users' => [1]],   // a plain list works too
'triggers'          => [
    'failed_login' => ['enabled' => true, 'threshold' => 5, 'window_minutes' => 15],
],
'progressive'       => ['enabled' => true, 'multiplier' => 2, 'max_duration' => 1440],
```

An array without `enabled` counts as on. `progressive` in array form goes directly under `account_lockout`, or under `lockout_duration`.

> **Note:** Up to 1.0.1, the plain `true` / `false` form was ignored: permanent lockout was on, and a trigger could not be turned off.

## `advanced_sessions`

| Setting | Default | Used by |
|---|---|---|
| `binding.ip_address`, `binding.user_agent` | `true` | `validateSessionBindings()`. Also takes an array, such as `['enabled' => true, 'strictness' => 'subnet']` for `ip_address` (`exact` or `subnet`) and `'browser_only'` for `user_agent` (`exact` or `browser_only`) |
| `rotation.enabled`, `rotation.interval_minutes` | `true`, `30` | `shouldRotateSession()` |
| `timeouts.absolute_minutes` | `480` | `createSession()`, and the `session.active` middleware |
| `timeouts.idle_minutes` | `30` | `isSessionExpired()`, and the `session.active` middleware |
| `timeouts.idle_warning_minutes` | `25` | `isApproachingIdleTimeout()` |
| `concurrent_sessions.*` | `true`, `5`, `oldest` | `enforceSessionLimit()` |

Nothing here happens by itself. Your app calls these methods or adds the middleware; see [Session management](../usage/session-management.md).

## `step_up_authentication`

```php
'step_up_authentication' => [
    'timeout_minutes' => 15,   // how long a confirmation counts
    'routes'          => [],   // e.g. ['login' => '/sign-in', 'password' => ['confirm' => '/confirm']]
],
```

`routes` maps a route name the middleware uses (`login`, `password.confirm`) to a path of your own. The dot is a level in the array, so `password.confirm` is written as `'password' => ['confirm' => …]`.
