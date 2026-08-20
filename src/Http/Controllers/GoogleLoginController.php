<?php

namespace Inb\SsoGoogle\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inb\SsoGoogle\Contracts\CompletesSsoLogin;
use Inb\SsoGoogle\Contracts\ResolvesSsoUser;
use Inb\SsoGoogle\Events\SsoLoginRejected;
use Inb\SsoGoogle\Events\SsoLoginSucceeded;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleLoginController extends Controller
{
    public function redirect()
    {
        return Socialite::driver('google')
            ->scopes(config('sso-google.scopes'))
            ->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            SsoLoginRejected::dispatch('', 'google_error');

            return $this->rejected();
        }

        $allowedHd = config('sso-google.allowed_hd');

        if ($allowedHd && ($googleUser->user['hd'] ?? null) !== $allowedHd) {
            SsoLoginRejected::dispatch($googleUser->getEmail() ?? '', 'hd_mismatch');

            return $this->rejected();
        }

        $user = app(ResolvesSsoUser::class)->resolve($googleUser);

        if (! $user) {
            SsoLoginRejected::dispatch($googleUser->getEmail() ?? '', 'user_not_found');

            return $this->rejected();
        }

        SsoLoginSucceeded::dispatch($user, $googleUser);

        return app(CompletesSsoLogin::class)->complete($request, $user);
    }

    private function rejected(): RedirectResponse
    {
        return redirect()->route(config('sso-google.login_route'))->withErrors([
            'email' => __('No account found for this email. Contact an administrator.'),
        ]);
    }
}
