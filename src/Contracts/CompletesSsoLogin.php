<?php

namespace Inb\SsoGoogle\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

interface CompletesSsoLogin
{
    /**
     * Establish (or defer, e.g. behind a second factor) the application
     * session for a user a Google login has already matched.
     */
    public function complete(Request $request, Authenticatable $user): RedirectResponse;
}
