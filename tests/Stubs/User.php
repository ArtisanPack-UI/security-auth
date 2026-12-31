<?php

declare( strict_types=1 );

namespace Tests\Stubs;

use ArtisanPackUI\SecurityAuth\TwoFactor\TwoFactorAuthenticatable;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A plain user model, as an app has it.
 */
class User extends Authenticatable
{
    use TwoFactorAuthenticatable;

    protected $table = 'users';

    protected $guarded = [];
}
