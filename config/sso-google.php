<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Allowed Hosted Domain
    |--------------------------------------------------------------------------
    |
    | When set, only Google accounts whose "hd" claim matches this value may
    | log in. Leave null to skip this check — matching an existing local
    | user by email is still required regardless of this setting.
    |
    */

    'allowed_hd' => env('SSO_GOOGLE_ALLOWED_HD') ?: null,

    /*
    |--------------------------------------------------------------------------
    | OAuth Scopes
    |--------------------------------------------------------------------------
    */

    'scopes' => ['openid', 'profile', 'email'],

    /*
    |--------------------------------------------------------------------------
    | Login Route
    |--------------------------------------------------------------------------
    |
    | Route name to send a rejected Google login back to. Defaults to
    | Fortify's own "login" route; the host app may override this (in its
    | own config/sso-google.php, merged over this default) if it uses a
    | different login screen — e.g. a Nova-only app pointing this at
    | "nova.pages.login" instead.
    |
    */

    'login_route' => 'login',

];
