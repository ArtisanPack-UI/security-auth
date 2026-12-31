<?php

declare( strict_types=1 );

use ArtisanPackUI\SecurityAuth\Livewire\PasswordStrengthMeter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

it( 'scores the password it is given and colours the result', function ( string $password, string $bar ): void {
    Livewire::test( PasswordStrengthMeter::class, ['password' => $password] )
        ->assertSeeHtml( $bar )->assertDontSeeHtml( 'bg-gray-400' );
} )->with( [
    'weak'   => ['abc', 'bg-red-500'],
    'strong' => ['vK9#mQ2$xT7!pL4@wR', 'bg-green-500'],
] );

it( 'gives each score its own colour', function ( int $score, string $colour ): void {
    $meter        = new PasswordStrengthMeter();
    $meter->score = $score;

    $html = view( 'security-auth::livewire.password-strength-meter', [
        'password' => 'x', 'label' => 'Label', 'crackTime' => '', 'feedback' => [], 'requirements' => [],
    ] );

    expect( $meter->getProgressColor() )->toBe( $colour )
        ->and( file_get_contents( $html->getPath() ) )->toContain( "'{$colour}'" );
} )->with( [[0, 'error'], [1, 'error'], [2, 'warning'], [3, 'info'], [4, 'success']] );

it( 'leaves out requirements that are turned off and counts characters, not bytes', function (): void {
    config( ['artisanpack.security-auth.passwordSecurity.complexity.requireSymbols' => false] );

    $meter = Livewire::test( PasswordStrengthMeter::class, ['password' => 'ééééé'] )
        ->assertSee( 'Contains number' )->assertDontSee( 'Contains special character' );

    expect( $meter->get( 'requirements' )['length']['met'] )->toBeFalse();
} );

it( 'logs a breach check that could not be done', function (): void {
    Http::fake( ['*' => Http::response( '', 503 )] );
    Log::spy();

    expect( app( ArtisanPackUI\SecurityAuth\Services\HaveIBeenPwnedService::class )->check( 'password' ) )->toBe( 0 );

    Log::shouldHaveReceived( 'warning' )->once();
} );
