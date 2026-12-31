<?php

declare( strict_types=1 );

use ArtisanPackUI\SecurityAuth\Authentication\Session\AdvancedSessionManager;
use ArtisanPackUI\SecurityAuth\Http\Middleware\EnsureSessionIsActive;
use ArtisanPackUI\SecurityAuth\Livewire\SessionManager;
use ArtisanPackUI\SecurityAuth\Models\UserSession;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware;
use Tests\Concerns\CreatesUsers;

uses( CreatesUsers::class );

const MAC_CHROME = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

beforeEach( function (): void {
    $this->setUpUsers();
    $this->user    = $this->createUser();
    $this->manager = app( AdvancedSessionManager::class );

    Route::get( 'login', fn () => 'login' )->name( 'login' );
    Route::middleware( ['web', 'session.active'] )->get( 'page', fn () => 'page' );
} );

function recordSession( Tests\Stubs\User $user, string $userAgent = MAC_CHROME ): UserSession
{
    $request = Request::create( '/', server: ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_USER_AGENT' => $userAgent] );

    return app( AdvancedSessionManager::class )->createSession( $user, $request, 'password' );
}

it( 'lists sessions and recognises the current one', function (): void {
    $other   = recordSession( $this->user );
    $current = recordSession( $this->user );

    $sessions = collect( Livewire::actingAs( $this->user )->test( SessionManager::class )
        ->assertSet( 'currentSessionId', $current->id )
        ->assertSee( 'Chrome on macOS' )->assertSee( 'This session' )->assertSee( 'Signed in via' )
        ->get( 'sessions' ) )->keyBy( 'id' );

    expect( $sessions )->toHaveCount( 2 )
        ->and( $sessions[ $current->id ]['is_current'] )->toBeTrue()
        ->and( $sessions[ $other->id ]['is_current'] )->toBeFalse();
} );

it( 'ends one other session', function (): void {
    $other   = recordSession( $this->user );
    $current = recordSession( $this->user );

    Livewire::actingAs( $this->user )->test( SessionManager::class )
        ->call( 'confirmTerminate', $other->id )->call( 'terminateSession', $other->id )
        ->assertSee( 'Session has been terminated.' );

    expect( UserSession::pluck( 'id' )->all() )->toBe( [$current->id] );
} );

it( 'does not end the current session, also when the browser changes the property', function (): void {
    $current = recordSession( $this->user );

    Livewire::actingAs( $this->user )->test( SessionManager::class )
        ->set( 'currentSessionId', 'something-else' )
        ->call( 'terminateSession', $current->id );

    expect( UserSession::count() )->toBe( 1 );
} );

it( 'does not end a session of someone else', function (): void {
    $theirs = recordSession( $this->createUser( 'bob' ) );
    recordSession( $this->user );

    Livewire::actingAs( $this->user )->test( SessionManager::class )
        ->call( 'terminateSession', $theirs->id )->assertSee( 'That session has already ended.' );

    expect( UserSession::find( $theirs->id ) )->not->toBeNull();
} );

it( 'ends all other sessions of this person only', function (): void {
    $theirs = recordSession( $this->createUser( 'bob' ) );
    recordSession( $this->user );
    recordSession( $this->user );
    $current = recordSession( $this->user );

    Livewire::actingAs( $this->user )->test( SessionManager::class )
        ->call( 'terminateAllOtherSessions' )->assertSee( '2 session(s) have been terminated.' );

    expect( UserSession::pluck( 'id' )->sort()->values()->all() )
        ->toBe( collect( [$theirs->id, $current->id] )->sort()->values()->all() );
} );

it( 'honours bindings that are turned off', function ( mixed $setting, bool $valid ): void {
    config( ['artisanpack.security-auth.advanced_sessions.binding' => ['ip_address' => $setting, 'user_agent' => $setting]] );

    $elsewhere = Request::create( '/', server: ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Other'] );

    expect( $this->manager->validateSessionBindings( recordSession( $this->user ), $elsewhere )['valid'] )->toBe( $valid );
} )->with( [
    'on'               => [true, false],
    'off'              => [false, true],
    'array, on'        => [['enabled' => true, 'strictness' => 'exact'], false],
    'array, off'       => [['enabled' => false], true],
    'array, no switch' => [['strictness' => 'none'], true],
] );

it( 'names browsers and systems', function ( string $userAgent, string $browser, string $system ): void {
    expect( ( new UserSession( ['user_agent' => $userAgent] ) )->getParsedUserAgent() )
        ->toBe( ['browser' => $browser, 'os' => $system] );
} )->with( [
    [MAC_CHROME, 'Chrome', 'macOS'],
    [MAC_CHROME . ' Edg/140.0.0.0', 'Edge', 'macOS'],
    ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1', 'Safari', 'iOS'],
    ['Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 Chrome/140.0.0.0 Mobile Safari/537.36', 'Chrome', 'Android'],
] );

it( 'lets a browser with an active session through', function (): void {
    $session = recordSession( $this->user );

    $this->actingAs( $this->user )->withSession( ['advanced_session_id' => $session->id] )->get( 'page' )->assertOk();
} );

it( 'lets a browser through that signed in before sessions were recorded', function (): void {
    session()->forget( 'advanced_session_id' );

    $this->actingAs( $this->user )->get( 'page' )->assertOk();
} );

it( 'signs a browser out when its session is over', function ( Closure $end ): void {
    $session = recordSession( $this->user );
    $end( $session, $this );

    $this->actingAs( $this->user )->withSession( ['advanced_session_id' => $session->id] )
        ->get( 'page' )->assertRedirect( 'login' )->assertSessionHas( 'error' );

    $this->assertGuest();
} )->with( [
    'ended'         => [fn ( $session ) => $session->delete()],
    'marked ended'  => [fn ( $session ) => $session->update( ['terminated_at' => now()] )],
    'too old'       => [fn ( $session ) => $session->update( ['expires_at' => now()->subMinute()] )],
    'idle'          => [fn ( $session ) => $session->update( ['last_activity_at' => now()->subMinutes( 31 )] )],
    'someone else'  => [fn ( $session, $test ) => $session->update( ['user_id' => $test->createUser( 'bob' )->id] )],
] );

it( 'answers API clients with a 401 when the session is over', function (): void {
    $this->actingAs( $this->user )->withSession( ['advanced_session_id' => 'gone'] )->getJson( 'page' )->assertUnauthorized();
} );

it( 'keeps the time of last activity up to date', function (): void {
    $session = recordSession( $this->user );
    $this->travel( 20 )->minutes();
    $this->actingAs( $this->user )->withSession( ['advanced_session_id' => $session->id] )->get( 'page' )->assertOk();
    $this->travel( 20 )->minutes();
    $this->get( 'page' )->assertOk();
} );

it( 'also runs on Livewire requests of pages that use it', function (): void {
    expect( app( PersistentMiddleware::class )->getPersistentMiddleware() )->toContain( EnsureSessionIsActive::class );
} );

it( 'signs a browser out after its session was ended elsewhere, set up as documented', function (): void {
    Event::listen( Login::class, function ( Login $event ): void {
        $this->manager->enforceSessionLimit( $event->user );
        $this->manager->createSession( $event->user, request(), 'password' );
    } );
    Route::middleware( 'web' )->get( 'sign-in', function (): string {
        Auth::attempt( ['email' => 'ann@example.com', 'password' => 'right-password'] );

        return 'signed in';
    } );

    $this->get( 'sign-in' )->assertOk();
    $this->get( 'page' )->assertOk();

    $this->manager->terminateAllSessions( $this->user );

    $this->get( 'page' )->assertRedirect( 'login' );
    $this->assertGuest();
} );

it( 'also ends pages that are already open', function ( string $accept, int $status ): void {
    Route::middleware( ['web', 'session.active'] )
        ->get( 'open-page', fn () => Blade::render( '<livewire:password-strength-meter />' ) );

    $current = recordSession( $this->user );
    $html    = $this->actingAs( $this->user )->get( 'open-page' )->assertOk()->getContent();

    preg_match( '/wire:snapshot="([^"]+)"/', $html, $found );
    $update = fn () => $this->postJson( Livewire::getUpdateUri(), [
        'components' => [
            [
                'snapshot' => htmlspecialchars_decode( $found[1], ENT_QUOTES ),
                'updates'  => [],
                'calls'    => [],
            ],
        ],
    ], ['X-Livewire' => 'true', 'Accept' => $accept] );

    $update()->assertOk();

    UserSession::whereKey( $current->id )->delete();

    // Livewire 4 remembers for one request which middleware ran.
    Livewire::flushState();

    $update()->assertStatus( $status );
    $this->assertGuest();
} )->with( [
    'a browser'           => ['*/*', 302],
    'a request for JSON'  => ['application/json', 401],
] );

it( 'keeps a browser signed in when a request overlaps a rotation', function (): void {
    $old = recordSession( $this->user );
    $new = $this->manager->rotateSession( $this->manager->rotateSession( $old ) );

    // The overlapping request started with the old ID.
    $this->actingAs( $this->user )->withSession( ['advanced_session_id' => $old->id] )->get( 'page' )
        ->assertOk()->assertSessionHas( 'advanced_session_id', $new->id );

    $this->manager->terminateSession( $new->id );

    $this->withSession( ['advanced_session_id' => $old->id] )->get( 'page' )->assertRedirect( 'login' );
} );

it( 'does not sign out an active person early when the idle timeout is short', function (): void {
    config( ['artisanpack.security-auth.advanced_sessions.timeouts.idle_minutes' => 1] );
    $session = recordSession( $this->user );
    $this->actingAs( $this->user );

    foreach ( range( 1, 3 ) as $request ) {
        $this->travel( 45 )->seconds();
        $this->withSession( ['advanced_session_id' => $session->id] )->get( 'page' )->assertOk();
    }

    $this->travel( 61 )->seconds();
    $this->withSession( ['advanced_session_id' => $session->id] )->get( 'page' )->assertRedirect( 'login' );
} );
