<?php

declare( strict_types=1 );

use ArtisanPackUI\SecurityAuth\Authentication\Lockout\AccountLockoutManager;
use ArtisanPackUI\SecurityAuth\Livewire\AccountLockoutStatus;
use ArtisanPackUI\SecurityAuth\Models\AccountLockout;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Concerns\CreatesUsers;

uses( CreatesUsers::class );

beforeEach( function (): void {
    $this->setUpUsers();
    $this->user    = $this->createUser();
    $this->lockout = app( AccountLockoutManager::class );

    Route::middleware( ['web', 'check.lockout'] )->group( function (): void {
        Route::get( 'login', fn () => 'login' )->name( 'login' );
        Route::post( 'login', fn () => 'signed in' );
        Route::get( 'page', fn () => 'page' );
    } );
} );

function failSignIn( AccountLockoutManager $lockout, ?Tests\Stubs\User $user, string $ip = '127.0.0.1', int $times = 5 ): array
{
    foreach ( range( 1, $times ) as $try ) {
        $result = $lockout->recordFailedAttempt( 'failed_login', $user, $ip );
    }

    return $result;
}

function lockTypesOverADay( AccountLockoutManager $lockout, Tests\Stubs\User $user ): array
{
    $types = [];

    foreach ( range( 1, 7 ) as $round ) {
        $types[] = failSignIn( $lockout, $user )['lockout']->lockout_type;
        test()->travel( 3 )->hours();
    }

    return $types;
}

it( 'never locks for good while permanent lockout is off', function (): void {
    expect( lockTypesOverADay( $this->lockout, $this->user ) )->not->toContain( 'permanent' );
} );

it( 'locks for good when permanent lockout is on', function ( mixed $setting ): void {
    config( ['artisanpack.security-auth.account_lockout.permanent_lockout' => $setting] );

    expect( lockTypesOverADay( $this->lockout, $this->user ) )->toContain( 'permanent' );
} )->with( ['boolean' => [true], 'array' => [['enabled' => true, 'after_temporary_count' => 2]], 'array without enabled' => [['after_temporary_count' => 2]]] );

it( 'honours a trigger that is turned off', function ( mixed $setting ): void {
    config( ['artisanpack.security-auth.account_lockout.triggers.failed_login' => $setting] );

    expect( failSignIn( $this->lockout, $this->user )['locked'] )->toBeFalse();
} )->with( ['boolean' => [false], 'array' => [['enabled' => false]]] );

it( 'still reads the threshold of a trigger from its array form', function (): void {
    config( ['artisanpack.security-auth.account_lockout.triggers.failed_login' => ['enabled' => true, 'threshold' => 2]] );

    expect( failSignIn( $this->lockout, $this->user, times: 2 )['locked'] )->toBeTrue();
} );

it( 'does not lock while account lockout is off', function (): void {
    config( ['artisanpack.security-auth.account_lockout.enabled' => false] );

    expect( failSignIn( $this->lockout, $this->user )['locked'] )->toBeFalse();
} );

it( 'honours soft lockout that is turned off', function ( mixed $setting ): void {
    config( ['artisanpack.security-auth.account_lockout.soft_lockout' => $setting] );

    expect( failSignIn( $this->lockout, $this->user )['lockout']->lockout_type )->toBe( 'temporary' );
} )->with( ['boolean' => [false], 'array' => [['enabled' => false]]] );

it( 'reads progressive durations from both places', function ( array $config, int $expected ): void {
    foreach ( $config as $key => $value ) {
        config( ["artisanpack.security-auth.account_lockout.{$key}" => $value] );
    }

    expect( $this->lockout->calculateProgressiveDuration( 3 ) )->toBe( $expected );
} )->with( [
    'shipped'     => [[], 20],
    'turned off'  => [['lockout_duration.progressive' => false], 5],
    'array'       => [['progressive' => ['enabled' => true, 'multiplier' => 3, 'max_duration' => 30]], 30],
    'array, off'  => [['progressive' => ['enabled' => false]], 5],
] );

it( 'reads the whitelist as a plain list and as an array of kinds', function ( array $whitelist, bool $ip, bool $user ): void {
    config( ['artisanpack.security-auth.account_lockout.whitelist' => $whitelist] );

    expect( $this->lockout->isWhitelisted( null, '10.0.0.1' ) )->toBe( $ip )
        ->and( $this->lockout->isWhitelisted( $this->user, '10.0.0.2' ) )->toBe( $user );
} )->with( [
    'plain'     => [['10.0.0.1', 1], true, true],
    'by kind'   => [['ips' => ['10.0.0.1'], 'users' => [1]], true, true],
    'ips only'  => [['ips' => ['10.0.0.1']], true, false],
    'empty'     => [[], false, false],
] );

it( 'clears the counter of the trigger name from the 1.0 docs', function (): void {
    foreach ( range( 1, 4 ) as $try ) {
        $this->lockout->recordFailedAttempt( 'login', $this->user, '127.0.0.1' );
    }

    $this->lockout->clearFailedAttempts( $this->user, '127.0.0.1' );

    expect( $this->lockout->recordFailedAttempt( 'login', $this->user, '127.0.0.1' )['locked'] )->toBeFalse();
} );

it( 'does not lock the address when a person is locked', function (): void {
    failSignIn( $this->lockout, $this->user );

    expect( $this->lockout->isUserLocked( $this->user ) )->toBeTrue()
        ->and( $this->lockout->isIpLocked( '127.0.0.1' ) )->toBeFalse()
        ->and( AccountLockout::first()->ip_address )->toBe( '127.0.0.1' );

    $this->actingAs( $this->createUser( 'bob' ) )->get( 'page' )->assertOk();
} );

it( 'still locks an address without a person', function (): void {
    failSignIn( $this->lockout, null );

    expect( $this->lockout->isIpLocked( '127.0.0.1' ) )->toBeTrue();
} );

it( 'returns the time left as whole seconds', function (): void {
    $lockout = $this->lockout->lockUser( $this->user, 'Test', 'temporary', 10 );

    expect( $lockout->getRemainingSeconds() )->toBeInt()->toBeGreaterThan( 590 )->toBeLessThanOrEqual( 600 );
} );

it( 'sends a person with a temporary lock to the sign-in page', function (): void {
    $this->lockout->lockUser( $this->user, 'Test', 'temporary', 10 );

    $this->actingAs( $this->user )->get( 'page' )
        ->assertRedirect( 'login' )
        ->assertSessionHas( 'error', 'Too many failed attempts. Please try again in 10 minute(s).' );
    $this->assertGuest();
} );

it( 'answers a soft lock on a page without a redirect loop', function (): void {
    $this->lockout->lockUser( $this->user, 'Test', 'soft', 5 );

    $this->actingAs( $this->user )->get( 'page' )->assertStatus( 423 )->assertHeader( 'Retry-After' );
} );

it( 'sends a form back with a warning on a soft lock', function (): void {
    $this->lockout->lockUser( $this->user, 'Test', 'soft', 5 );

    $this->actingAs( $this->user )->from( 'login' )->post( 'login' )
        ->assertRedirect( 'login' )->assertSessionHas( 'warning' );
} );

it( 'answers a locked address on the sign-in page without a redirect loop', function (): void {
    $this->lockout->lockIp( '127.0.0.1', 10, 'Test' );

    $this->get( 'page' )->assertRedirect( 'login' );
    $this->get( 'login' )->assertStatus( 423 );
} );

it( 'tells API clients the seconds left', function (): void {
    $this->lockout->lockIp( '127.0.0.1', 10, 'Test' );

    $this->getJson( 'page' )->assertStatus( 423 )->assertJsonPath( 'lockout_type', 'temporary' );
} );

it( 'locks a person from the command line', function ( array $options, string $type, bool $ends ): void {
    $this->artisan( 'security:lockout', ['action' => 'lock', '--reason' => 'Told so', ...$options] )->assertSuccessful();

    $lockout = AccountLockout::sole();

    expect( $lockout->lockout_type )->toBe( $type )
        ->and( $lockout->reason )->toBe( 'Told so' )
        ->and( null !== $lockout->expires_at )->toBe( $ends );
} )->with( [
    'person'            => [['--user' => 'ann@example.com', '--duration' => 30], 'temporary', true],
    'person by ID'      => [['--user' => '1'], 'temporary', true],
    'person for good'   => [['--user' => 'ann@example.com', '--permanent' => true], 'permanent', false],
    'address'           => [['--ip' => '10.0.0.1'], 'temporary', true],
    'address for good'  => [['--ip' => '10.0.0.1', '--permanent' => true], 'permanent', false],
] );

it( 'unlocks everything a person has from the command line, and says when there was nothing', function (): void {
    $this->lockout->lockUser( $this->user, 'One' );
    $this->lockout->lockUser( $this->user, 'Two' );

    $this->artisan( 'security:lockout', ['action' => 'unlock', '--user' => 'ann@example.com'] )
        ->expectsOutput( 'Unlocked account for user: ann@example.com' )->assertSuccessful();

    expect( $this->lockout->isUserLocked( $this->user ) )->toBeFalse();

    $this->artisan( 'security:lockout', ['action' => 'unlock', '--user' => 'ann@example.com'] )
        ->expectsOutput( 'No active lockout for user: ann@example.com' )->assertSuccessful();
} );

it( 'shows when a lock ends and which one is active', function (): void {
    AccountLockout::create( ['user_id' => $this->user->id, 'reason' => 'Old one', 'locked_at' => now()->subDay(), 'expires_at' => now()->subHours( 20 )] );
    $this->travel( 1 )->minutes();
    $this->lockout->lockUser( $this->user, 'New one', 'temporary', 30 );

    Livewire::actingAs( $this->user )->test( AccountLockoutStatus::class )
        ->assertSee( 'Unlocks' )
        ->assertSee( '30 minutes left' )
        ->assertSeeInOrder( ['Recent lockout history', '30 minutes', 'Active', '240 minutes', 'Ended'] );
} );

it( 'shows every kind of lock', function ( string $type ): void {
    $this->lockout->lockUser( $this->user, 'Test', $type, 5 );

    Livewire::actingAs( $this->user )->test( AccountLockoutStatus::class )->assertOk();
} )->with( ['temporary', 'soft', 'permanent'] );

it( 'stops and says so when the app cancels an unlock', function ( array $target, string $output ): void {
    $this->lockout->lockUser( $this->user, 'Test' );
    $this->lockout->lockIp( '10.0.0.9', 5, 'Test' );
    AccountLockout::updating( fn () => false );

    $this->artisan( 'security:lockout', ['action' => 'unlock'] + $target )->expectsOutput( $output )->assertFailed();

    AccountLockout::flushEventListeners();
    expect( AccountLockout::active()->count() )->toBe( 2 );
} )->with( [
    'person'  => [['--user' => 'ann@example.com'], 'Could not unlock user: ann@example.com. Saving was cancelled.'],
    'address' => [['--ip' => '10.0.0.9'], 'Could not unlock IP address: 10.0.0.9. Saving was cancelled.'],
    'all'     => [['--all' => true], '2 lockout(s) could not be ended, because saving was cancelled.'],
] );
