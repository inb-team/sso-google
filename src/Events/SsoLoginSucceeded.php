<?php

namespace Inb\SsoGoogle\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;
use Laravel\Socialite\Contracts\User as SocialiteUser;

class SsoLoginSucceeded
{
    use Dispatchable;

    public function __construct(
        public readonly Authenticatable $user,
        public readonly SocialiteUser $googleUser,
    ) {}
}
