---
title: Session Management
---

# Session Management

`AdvancedSessionManager` (bound to `SessionSecurityInterface`) keeps a record of where people are signed in. The records are rows in `user_sessions`, next to Laravel's own session.

The package doesn't do any of this by itself. Your app does three things: record a session at sign-in, show the list, and add the `session.active` middleware so that ending a session signs that browser out.

## Recording a session at sign-in

```php
use ArtisanPackUI\SecurityAuth\Authentication\Session\AdvancedSessionManager;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;

Event::listen( Login::class, function ( Login $event ): void {
    $sessions = app( AdvancedSessionManager::class );

    $sessions->enforceSessionLimit( $event->user );   // optional
    $sessions->createSession( $event->user, request(), 'password' );
} );
```

This stores the address, the user agent and the sign-in method, and puts the ID of the row in the session as `advanced_session_id`. The place is not looked up, so the list shows "Unknown location" unless you fill the `location` column.

## Signing out ended sessions

> **Note:** Ending a session deletes its row. It does **not** sign that browser out unless your routes use `session.active`. Earlier versions of this page said otherwise.

```php
Route::middleware( ['auth', 'session.active'] )->group( function (): void {
    // ...
} );
```

On each request the middleware signs the browser out if its recorded session

- was ended,
- is older than `timeouts.absolute_minutes` (8 hours by default), or
- was idle for longer than `timeouts.idle_minutes` (30 minutes by default).

It also keeps the time of last activity up to date. Look at both timeouts before you add it.

Browsers without a recorded session are let through, so nobody is signed out when you add it. People who signed in before you started recording are not in the list, and can't be signed out from it, until they sign in again.

A "remember me" cookie can sign a browser in again after its Laravel session ran out. To rule that out when someone ends their sessions, renew the token too:

```php
$user->setRememberToken( Str::random( 60 ) );
$user->save();
```

## Ending sessions

```php
$sessions->terminateSession( $sessionId );                        // one
$sessions->terminateOtherSessions( $user, $currentSessionId );    // all except one
$sessions->terminateAllSessions( $user );                         // all of a person
```

`terminateSession()` doesn't check whose session it is. Check that yourself when the ID comes from a request. The `SessionManager` component does.

## Listing sessions

```php
$sessions->getUserSessions( $user );        // Collection<UserSession>
$sessions->getCurrentSession( $request );   // ?UserSession
```

The [`SessionManager` component](livewire-components.md) shows this list with buttons to end sessions.

## Bindings

```php
$result = $sessions->validateSessionBindings( $session, $request );

if ( ! $result['valid'] ) {
    // $result['violations']: 'ip_address', 'user_agent_mismatch'
}
```

Nothing calls this for you, `session.active` included. People on mobile networks change address often, so think about what you do with a violation.

## Rotation

```php
$session = $sessions->rotateSession( $session );
```

Gives the record a new ID. Requests that were already running with the old ID go on with the new one; for this the cache has to be shared between your servers. It doesn't change Laravel's session ID; call `session()->regenerate()` for that. `shouldRotateSession()` tells you whether `rotation.interval_minutes` has passed.

## Session limit

`enforceSessionLimit( $user )` ends the oldest sessions until there is room for one more within `concurrent_sessions.max_sessions`. Call it before `createSession()`.

## Cleaning up

`pruneExpiredSessions()` deletes rows past their `expires_at`. Call it from your scheduler.
