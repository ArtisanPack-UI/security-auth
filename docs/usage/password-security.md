---
title: Password Security
---

# Password Security

`PasswordSecurityService` (bound to `PasswordSecurityServiceInterface`) is the orchestrator. Four validation rules wrap individual concerns:

- `PasswordComplexity` — length, uppercase, lowercase, numbers, symbols
- `NotCompromised` — HaveIBeenPwned breach check
- `PasswordHistoryRule` — disallow reuse of previous N passwords
- `PasswordPolicy` — at least 8 characters, mixed case, numbers and symbols, plus the breach check. It doesn't read the `complexity` settings, and doesn't check history or expiration

## Use the composite rule

The simplest path:

```php
use ArtisanPackUI\SecurityAuth\Rules\PasswordPolicy;

$request->validate([
    'password' => ['required', 'confirmed', new PasswordPolicy],
]);
```

## Use individual rules for finer control

```php
use ArtisanPackUI\SecurityAuth\Rules\PasswordComplexity;
use ArtisanPackUI\SecurityAuth\Rules\NotCompromised;
use ArtisanPackUI\SecurityAuth\Rules\PasswordHistoryRule;

$request->validate([
    'password' => [
        'required',
        'confirmed',
        new PasswordComplexity( $user ),
        new NotCompromised,
        new PasswordHistoryRule( $user ),
    ],
]);
```

## Recording a new password

After successful update, record it in history so future changes can't reuse it:

```php
use ArtisanPackUI\SecurityAuth\Contracts\PasswordSecurityServiceInterface;

$user->password = Hash::make( $request->input('password') );
$user->save();

app( PasswordSecurityServiceInterface::class )
    ->recordPassword( $user->password, $user );
```

The service writes a `PasswordHistory` row and keeps the last `passwordSecurity.history.count`.

> **Note:** `PasswordHistoryRule` works only if your user model has a `passwordExistsInHistory( string $password ): bool` method. Without it the rule accepts everything. `PasswordSecurityService::isInHistory( $password, $user )` and the `password.policy` middleware need no method on the model.

## Checking against HaveIBeenPwned without writing

`HaveIBeenPwnedService` uses k-anonymity — only the first 5 chars of the SHA-1 hash leave your server.

```php
use ArtisanPackUI\SecurityAuth\Services\HaveIBeenPwnedService;

$service = app( HaveIBeenPwnedService::class );
$compromisedCount = $service->check( $password );   // 0 = not seen, >0 = times seen in breaches
if ( $service->isCompromised( $password ) ) {
    // refuse
}
```

## Expiration

`isExpired( $user )` and `daysUntilExpiration( $user )` read the `password_expires_at` column, which needs a `datetime` cast on your model. `isExpired()` also needs `passwordSecurity.expiration.enabled`.

The package doesn't fill the column, and doesn't ask anyone for a new password. Do both in your app:

```php
if ( app( PasswordSecurityServiceInterface::class )->isExpired( $user ) ) {
    return redirect()->route( 'password.edit' );
}
```

## Disabling individual checks

```php
'passwordSecurity' => [
    'breachChecking' => ['enabled' => false],   // skip HaveIBeenPwned
    'history'        => ['enabled' => false],   // allow reuse
    'expiration'     => ['enabled' => false],   // never expire
],
```

The rules then simply pass. Keep the other keys of these sections in your published config.
