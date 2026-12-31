---
title: Extending the Lockout Manager
---

# Extending the Lockout Manager

`AccountLockoutManager` is concrete (not interface-driven) — bound under `AccountLockoutInterface` for resolution. To customize behavior, subclass and rebind.

## Common extension points

### Add notification on lockout

Locks from failed attempts fire the `AccountLocked` event; listen for that. To also notify people about manual locks, override `lockUser()`:

```php
namespace App\Auth;

use ArtisanPackUI\SecurityAuth\Authentication\Lockout\AccountLockoutManager as BaseManager;
use ArtisanPackUI\SecurityAuth\Models\AccountLockout;
use Illuminate\Contracts\Auth\Authenticatable;

class NotifyingLockoutManager extends BaseManager
{
    public function lockUser(
        Authenticatable $user,
        string $reason,
        string $lockoutType = 'temporary',
        ?int $durationMinutes = null,
        array $metadata = [],
    ): AccountLockout {
        $lockout = parent::lockUser( $user, $reason, $lockoutType, $durationMinutes, $metadata );

        $user->notify( new \App\Notifications\AccountLocked( $lockout ) );

        return $lockout;
    }
}
```

Register your subclass:

```php
$this->app->singleton( \ArtisanPackUI\SecurityAuth\Authentication\Lockout\AccountLockoutManager::class, NotifyingLockoutManager::class );
$this->app->bind( \ArtisanPackUI\SecurityAuth\Authentication\Contracts\AccountLockoutInterface::class, NotifyingLockoutManager::class );
```

### Tier-based lockout durations

Vary the duration of manual locks by user tier. For locks from failed attempts, override the protected `calculateDuration( ?Authenticatable $user ): int` instead:

```php
class TieredLockoutManager extends BaseManager
{
    public function lockUser(
        Authenticatable $user,
        string $reason,
        string $lockoutType = 'temporary',
        ?int $durationMinutes = null,
        array $metadata = [],
    ): AccountLockout {
        $durationMinutes ??= match ( $user->tier ?? 'free' ) {
            'enterprise' => 5,
            'premium'    => 10,
            default      => 30,
        };

        return parent::lockUser( $user, $reason, $lockoutType, $durationMinutes, $metadata );
    }
}
```

### Skip lockout for trusted IPs

For a fixed list, use the `whitelist` setting. For anything else, override `recordFailedAttempt()`:

```php
class TrustedIpLockoutManager extends BaseManager
{
    public function recordFailedAttempt(
        string $trigger,
        ?Authenticatable $user = null,
        ?string $ipAddress = null,
    ): array {
        if ( in_array( $ipAddress, config('security.trusted_ips', []), true ) ) {
            return ['locked' => false, 'lockout' => null, 'attempts_remaining' => PHP_INT_MAX];
        }

        return parent::recordFailedAttempt( $trigger, $user, $ipAddress );
    }
}
```

## Conventions

- **Preserve event firing.** `recordFailedAttempt()` dispatches `AccountLocked`. Call the parent rather than reimplementing it. `lockUser()` and `lockIp()` don't dispatch the event.
- **Return types must match.** The contract returns `AccountLockout` from lock methods; your overrides must too.
- **Keep manager state minimal.** The base class is mostly stateless — derived state lives in the DB rows. Your overrides should match that pattern.
