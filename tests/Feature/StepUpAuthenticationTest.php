<?php

declare( strict_types=1 );

use ArtisanPackUI\SecurityAuth\Http\Middleware\StepUpAuthentication;
use ArtisanPackUI\SecurityAuth\Livewire\StepUpAuthenticationModal;
use ArtisanPackUI\SecurityAuth\Mail\TwoFactorCodeMailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Concerns\CreatesUsers;

uses( CreatesUsers::class );

beforeEach( function (): void {
    config( ['app.url' => 'https://app.test'] );
    $this->setUpUsers();
    $this->user = $this->createUser();

    Route::middleware( ['web', 'step-up'] )->get( 'danger', fn () => 'danger' );
} );

it( 'asks again once the confirmation is too old', function ( Closure $confirmedAt, int $status ): void {
    $this->freezeTime();

    $this->actingAs( $this->user )
        ->withSession( ['step_up_authenticated_at' => $confirmedAt()] )
        ->get( 'danger' )->assertStatus( $status );
} )->with( [
    'just now'             => [fn () => now(), 200],
    '14 minutes ago'       => [fn () => now()->subMinutes( 14 ), 200],
    '16 minutes ago'       => [fn () => now()->subMinutes( 16 ), 302],
    '3 hours ago'          => [fn () => now()->subHours( 3 ), 302],
    'a year ago'           => [fn () => now()->subYear(), 302],
    'as text, just now'    => [fn () => now()->toJSON(), 200],
    'as text, 3 hours ago' => [fn () => now()->subHours( 3 )->toJSON(), 302],
    'in the future'        => [fn () => now()->addHour(), 302],
    'not a date'           => [fn () => 'nonsense', 302],
    'never'                => [fn () => null, 302],
] );

it( 'uses the configured time', function (): void {
    config( ['artisanpack.security-auth.step_up_authentication.timeout_minutes' => 60] );
    session( ['step_up_authenticated_at' => now()->subMinutes( 45 )] );

    expect( StepUpAuthentication::isFresh() )->toBeTrue()
        ->and( StepUpAuthentication::isFresh( 30 ) )->toBeFalse();
} );

it( 'stops after five wrong passwords, and starts again later', function (): void {
    $dialog = Livewire::actingAs( $this->user )->test( StepUpAuthenticationModal::class )->call( 'openModal' );

    foreach ( range( 1, 5 ) as $try ) {
        $dialog->set( 'password', "wrong-{$try}" )->call( 'verifyPassword' )->assertSet( 'error', 'Invalid password.' );
    }

    $dialog->set( 'password', 'right-password' )->call( 'verifyPassword' )->assertSet( 'show', true )->assertSee( 'Too many tries' );

    // A new dialog doesn't start a new count.
    Livewire::actingAs( $this->user )->test( StepUpAuthenticationModal::class )->call( 'openModal' )
        ->set( 'password', 'right-password' )->call( 'verifyPassword' )->assertSet( 'show', true );

    $this->travel( 16 )->minutes();

    $dialog->set( 'password', 'right-password' )->call( 'verifyPassword' )->assertSet( 'show', false );

    expect( StepUpAuthentication::isFresh() )->toBeTrue();
} );

it( 'goes back to the page that asked, once', function (): void {
    session( ['step_up_intended_url' => 'https://app.test/danger'] );

    Livewire::actingAs( $this->user )->test( StepUpAuthenticationModal::class )->call( 'openModal' )
        ->set( 'password', 'right-password' )->call( 'verifyPassword' )->assertRedirect( 'https://app.test/danger' );

    expect( session()->has( 'step_up_intended_url' ) )->toBeFalse();
} );

it( 'forgets wrong tries after a right password', function (): void {
    foreach ( range( 1, 3 ) as $round ) {
        Livewire::actingAs( $this->user )->test( StepUpAuthenticationModal::class )->call( 'openModal' )
            ->set( 'password', 'wrong' )->call( 'verifyPassword' )
            ->set( 'password', 'wrong' )->call( 'verifyPassword' )
            ->set( 'password', 'right-password' )->call( 'verifyPassword' )->assertSet( 'show', false );
    }
} );

it( 'confirms with a code that was sent by email', function (): void {
    Mail::fake();
    $this->user->forceFill( ['two_factor_enabled_at' => now()] )->save();

    $dialog = Livewire::actingAs( $this->user )->test( StepUpAuthenticationModal::class )
        ->call( 'openModal' )->set( 'method', '2fa' )->assertSee( 'Send me a code' )
        ->call( 'sendCode' )->assertSee( 'We’ve sent you a code.' );

    Mail::assertSent( TwoFactorCodeMailable::class, 1 );

    $code = session( 'two_factor_code' );

    $dialog->set( 'code', '000000' )->call( 'verify2fa' )->assertSet( 'error', 'Invalid verification code.' )
        ->set( 'code', " {$code} " )->call( 'verify2fa' )->assertSet( 'show', false );

    expect( StepUpAuthentication::isFresh() )->toBeTrue();
} );

it( 'says so when a code cannot be sent', function (): void {
    Mail::fake();
    $this->user->forceFill( ['two_factor_enabled_at' => now()] )->save();

    $dialog = Livewire::actingAs( $this->user )->test( StepUpAuthenticationModal::class )->call( 'openModal' );

    foreach ( range( 1, 3 ) as $time ) {
        $dialog->call( 'sendCode' )->assertSet( 'error', null );
    }

    $dialog->call( 'sendCode' )->assertSee( 'We couldn’t send a code.' );
} );

it( 'neither offers nor accepts codes from someone without two-factor', function (): void {
    Mail::fake();

    Livewire::actingAs( $this->user )->test( StepUpAuthenticationModal::class )->call( 'openModal' )
        ->assertSet( 'availableMethods', ['password'] )
        ->call( 'sendCode' )
        ->set( 'code', '123456' )->call( 'verify2fa' )->assertSet( 'show', true );

    Mail::assertNothingSent();
} );

it( 'opens on both event names', function ( string $event ): void {
    Livewire::actingAs( $this->user )->test( StepUpAuthenticationModal::class )
        ->dispatch( $event )->assertSet( 'show', true );
} )->with( ['step-up-required', 'open-step-up'] );

it( 'only goes on to addresses in this app', function ( string $url, bool $allowed ): void {
    $dialog = Livewire::actingAs( $this->user )->test( StepUpAuthenticationModal::class )->call( 'openModal' )
        ->set( 'redirectUrl', $url )->set( 'password', 'right-password' )->call( 'verifyPassword' );

    $allowed ? $dialog->assertRedirect( $url ) : $dialog->assertNoRedirect()->assertDispatched( 'step-up-complete' );
} )->with( [
    'path'             => ['/account?tab=1', true],
    'own address'      => ['https://app.test/account', true],
    'other site'       => ['https://evil.example/', false],
    'two slashes'      => ['//evil.example', false],
    'backslash'        => ['/\\evil.example', false],
    'tab'              => ["/\t/evil.example", false],
    'line break'       => ["/\n/evil.example", false],
    'script'           => ['javascript://app.test/%0aalert(1)', false],
    'user in address'  => ['https://app.test@evil.example/', false],
    'own host as user' => ['https://evil@app.test/', false],
] );
