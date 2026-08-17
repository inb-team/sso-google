<?php

namespace Inb\SsoGoogle\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Socialite\Contracts\User as SocialiteUser;

interface ResolvesSsoUser
{
    /**
     * Resolve the local user a successfully authenticated Google account is
     * allowed to log in as, or null to reject the login.
     */
    public function resolve(SocialiteUser $googleUser): ?Authenticatable;
}
