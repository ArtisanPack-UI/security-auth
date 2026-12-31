<?php

declare( strict_types=1 );

use ArtisanPackUI\SecurityAuth\SecurityAuth;
use ArtisanPackUI\SecurityAuth\SecurityAuthServiceProvider;
use Illuminate\Support\ServiceProvider;

it( 'binds the security-auth singleton', function (): void {
    expect( app( 'security-auth' ) )->toBeInstanceOf( SecurityAuth::class );
} );

it( 'returns the same instance on subsequent resolutions', function (): void {
    expect( app( 'security-auth' ) )->toBe( app( 'security-auth' ) );
} );

it( 'exposes the security_auth() helper', function (): void {
    expect( security_auth() )->toBeInstanceOf( SecurityAuth::class );
} );

it( 'publishes the views under the documented tag', function (): void {
    $paths = ServiceProvider::pathsToPublish( SecurityAuthServiceProvider::class, 'security-auth-views' );

    expect( $paths )->toHaveCount( 1 )
        ->and( array_key_first( $paths ) )->toBeDirectory();
} );
