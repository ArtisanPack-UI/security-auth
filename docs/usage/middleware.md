---
title: Middleware
---

# Middleware

Five middleware aliases register with Laravel's router. Apply per-route or in middleware groups.

## `two-factor`

Requires the authenticated user to have a verified 2FA session. Redirects to the 2FA challenge route when missing.

```php
Route::middleware(['auth', 'two-factor'])->group(function (): void {
    // Routes requiring 2FA verification this session
});
```

If the user hasn't enabled 2FA at all, the middleware allows the request through. It looks for `two_factor_verified` in the session; see [Two-factor authentication](two-factor.md).

## `password.policy`

Checks the `password` field of POST, PUT and PATCH requests against the complexity settings, the password history and known breaches. Put it on the routes where people choose a password:

```php
Route::post( '/register', RegisterController::class )->middleware( 'password.policy' );
Route::put( '/password', PasswordController::class )->middleware( ['auth', 'password.policy'] );
```

It lets every other request through. It doesn't look at expired passwords or at `force_password_change`. Don't put it on the sign-in route, or people with an older password can't sign in.

## `check.lockout`

Sends locked people and addresses to the sign-in page, or answers 423. See [Account lockout](account-lockout.md).

```php
Route::middleware('check.lockout')->group(function (): void {
    // Or apply to all routes via your kernel/middleware-group
});
```

Often applied globally to the `web` group so even unauthenticated routes (e.g. login page) refuse locked IPs.

## `step-up`

Requires a confirmation within `step_up_authentication.timeout_minutes`. See [Step-up authentication](step-up.md).

```php
Route::middleware('step-up')->group(function (): void {
    Route::delete('/account', [AccountController::class, 'destroy']);
});
```

## `session.active`

Signs a browser out when its recorded session was ended or ran out. Opt-in, since 1.0.2. It needs sessions that your app records; see [Session management](session-management.md).

```php
Route::middleware( ['auth', 'session.active'] )->group( function (): void {
    // ...
} );
```

It also runs on Livewire requests of pages that use it.

## Ordering

Combine in this order when stacking:

```php
Route::middleware(['auth', 'session.active', 'check.lockout', 'two-factor', 'step-up'])
    ->group(function (): void {
        // ...
    });
```

- `auth` first — establishes the user.
- `session.active` second — sign out ended sessions.
- `check.lockout` third — refuse locked before doing more work.
- `two-factor` fourth — verified 2FA for the session.
- `step-up` last — most expensive (interactive challenge) — only when everything else passed.
