<?php

declare( strict_types=1 );

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Stubs\User;

/**
 * Sets up a users table, the package's tables and a test user model.
 */
trait CreatesUsers
{
    protected function setUpUsers(): void
    {
        Schema::create( 'users', function ( Blueprint $table ): void {
            $table->id();
            $table->string( 'name' );
            $table->string( 'email' )->unique();
            $table->string( 'password' );
            $table->rememberToken();
            $table->timestamps();
        } );

        $this->artisan( 'migrate' )->run();

        config( ['auth.providers.users.model' => User::class] );
    }

    protected function createUser( string $name = 'ann' ): User
    {
        return User::create( [
            'name'     => $name,
            'email'    => "{$name}@example.com",
            'password' => Hash::make( 'right-password' ),
        ] );
    }
}
