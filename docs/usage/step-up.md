---
title: Step-Up Authentication
---

# Step-Up Authentication

Asks people to confirm it's them before a sensitive operation, even when they are signed in. For example before changing an email address or deleting an account.

## How it works

1. A signed-in person requests a route with the `step-up` middleware.
2. The middleware looks at `step_up_authenticated_at` in the session. If it is missing or older than `step_up_authentication.timeout_minutes`, it stores the address as `step_up_intended_url` and redirects to your route named `password.confirm`. API requests get a JSON answer instead.
3. Your page shows the `StepUpAuthenticationModal` component and opens it.
4. The person confirms with their password or a two-factor code.
5. The component stores the time and goes back to the stored address.

> **Note:** Up to 1.0.1, a confirmation never ran out on apps with Carbon 3 (Laravel 11 and later can use it). It now lasts as long as the setting says.

## Apply the middleware

```php
Route::middleware( ['auth', 'step-up'] )->group( function (): void {
    Route::get( '/api-tokens', [ApiTokenController::class, 'index'] );
    Route::get( '/account/delete', [AccountController::class, 'confirmDelete'] );
} );
```

After confirming, the browser goes back with a GET request. Protect the page that holds the form as well as the route it posts to.

## The page to confirm on

```php
Route::view( '/confirm', 'auth.confirm' )->middleware( 'auth' )->name( 'password.confirm' );
```

```blade
<livewire:step-up-authentication-modal />

<script>
    document.addEventListener( 'livewire:initialized', () => Livewire.dispatch( 'step-up-required' ) );
</script>
```

Without a `password.confirm` route, set a path with `step_up_authentication.routes`.

## Opening the dialog yourself

```blade
<button type="button" x-data x-on:click="$dispatch( 'open-step-up', { redirectUrl: '/account' } )">
    Edit account
</button>
```

`step-up-required` and `open-step-up` do the same. After a confirmation the dialog goes to `redirectUrl`, or to the address the middleware stored. Without either it dispatches `step-up-complete`.

`redirectUrl` has to be a path in your app or an address on the host of `app.url`. Anything else is ignored.

## Ways to confirm

- **Password.** Five wrong tries in 15 minutes, together with wrong codes, stop the dialog until the 15 minutes are over.
- **Two-factor code**, for people who have two-factor on. The dialog sends a code through the default provider. If your user model has a `validateTwoFactorCode( string $code ): bool` method, the dialog uses that instead and doesn't send anything.
- **Security keys and biometrics** are listed when the user model says it has them, but the dialog refuses them. They need `artisanpack-ui/security-advanced-auth` and code of your own.

## Checking in code

```php
use ArtisanPackUI\SecurityAuth\Http\Middleware\StepUpAuthentication;

if ( ! StepUpAuthentication::isFresh() ) {        // or isFresh( 5 ) for 5 minutes
    return redirect()->route( 'password.confirm' );
}

StepUpAuthentication::complete();   // after a check of your own
StepUpAuthentication::clear();      // ask again next time
```
