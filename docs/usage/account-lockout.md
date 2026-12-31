---
title: Account Lockout
---

# Account Lockout

`AccountLockoutManager` (bound to `AccountLockoutInterface`) handles both user-level and IP-level lockouts driven by failed-attempt counts.

## Recording a failed attempt

Trigger from your login flow:

```php
use ArtisanPackUI\SecurityAuth\Authentication\Contracts\AccountLockoutInterface;

$lockoutManager = app( AccountLockoutInterface::class );

// On failed login
$result = $lockoutManager->recordFailedAttempt(
    trigger: 'failed_login',
    user: $user,                   // optional — pass null for anonymous attempts
    ipAddress: $request->ip(),
);

// $result contains: ['locked' => bool, 'lockout' => ?AccountLockout, 'attempts_remaining' => int]
if ( $result['locked'] ) {
    // user just hit the lockout threshold — refuse login
}
```

Five tries in 15 minutes lock the person. With `user: null` they lock the address instead. A lock of a person keeps the address for your records, but doesn't lock other people at that address.

`trigger` should be one of the names under `account_lockout.triggers`. Tries are counted for each combination of person and address, so guesses from many addresses are not added up.

The first lock of a day is a soft one, and later ones are temporary and get longer. Permanent locks happen only when `permanent_lockout` is on. See [Configuration](../installation/configuration.md).

## Clearing failed attempts

On successful login, clear the counter:

```php
$lockoutManager->clearFailedAttempts(
    user: $user,
    ipAddress: $request->ip(),
);
```

## Manual locks

```php
$lockoutManager->lockUser(
    user: $user,
    reason: 'Suspicious activity detected',
    lockoutType: 'temporary',         // temporary | soft | permanent
    durationMinutes: 60,
    metadata: ['source' => 'admin'],
);

$lockoutManager->lockIp(
    ipAddress: $ip,
    durationMinutes: 240,
    reason: 'Credential stuffing detected',
);
```

## Checking lock state

```php
if ( $lockoutManager->isUserLocked( $user ) ) {
    abort(403, 'Account locked');
}

if ( $lockoutManager->isIpLocked( $request->ip() ) ) {
    abort(429, 'Too many failed attempts from this IP');
}

$activeLockout = $lockoutManager->getUserLockout( $user );  // ?AccountLockout
```

## Middleware

```php
Route::middleware(['auth', 'check.lockout'])->group(function (): void {
    // gated routes
});
```

- **Temporary and permanent locks:** a locked person is signed out and sent to the `login` route with an `error` message in the session. A locked address is sent there too. API requests get a 423 answer.
- **Soft locks:** pages answer 423, and forms go back with a `warning`. The session has `require_captcha`, but the package has no CAPTCHA; your app has to show and check one. The lock ends by itself.
- A page is never redirected to itself. If the `login` route has the middleware too, it answers 423.

## Lockout history

Each lock writes an `AccountLockout` row. Query it directly:

```php
use ArtisanPackUI\SecurityAuth\Models\AccountLockout;

AccountLockout::where('user_id', $user->id)
    ->orderByDesc('created_at')
    ->paginate();
```

The `AccountLockoutStatus` Livewire component surfaces this on the user's account page.

## CLI

```bash
php artisan security:lockout list
php artisan security:lockout list --user=user@example.com
php artisan security:lockout lock --user=user@example.com --duration=60 --reason="..."
php artisan security:lockout unlock --user=user@example.com
```

## Events

`AccountLocked` fires when failed attempts lock a person or an address. `lockUser()`, `lockIp()` and the command don't fire it. `$event->user` is null for an address:

```php
use ArtisanPackUI\SecurityAuth\Events\AccountLocked;

Event::listen( AccountLocked::class, function ( AccountLocked $event ): void {
    $event->user?->notify( new AccountLockedNotification( $event->lockout ) );
} );
```
