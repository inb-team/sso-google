# sso-google

Google OAuth2 login for Laravel applications, matched against an existing
local user by email. No account is ever auto-created — a Google login only
succeeds for an email that already has a user row in your application.

The package has **no opinion** about who is allowed to log in or how the
application session gets established — those are the two things your
application supplies itself, via two contracts (see below). This is what
keeps the package usable regardless of your User model, your 2FA setup (or
lack of one), or which admin panel / frontend stack sits on top of Laravel.

If you run more than one application behind the same Google Workspace (or
plain Google account) setup, adopting this package in each of them is what
makes logging into one *feel* like being logged into all of them — every
app independently redirects through the same already-authenticated Google
session. There's no shared session, cookie, or token exchanged between your
applications directly; Google itself is the only thing they have in common.

## How it works

1. A link/button on your login page points at `route('sso-google.redirect')`.
2. `GET /auth/google/redirect` sends the browser to Google via
   [Laravel Socialite](https://laravel.com/docs/socialite).
3. Google redirects back to `GET /auth/google/callback`. The package:
   - Rejects the login if `sso-google.allowed_hd` is set and Google's `hd`
     claim doesn't match it.
   - Asks your `ResolvesSsoUser` binding "who is this, and are they allowed
     in?" If it returns `null`, the login is rejected.
   - If a user is resolved, hands off to your `CompletesSsoLogin` binding
     to actually establish (or defer, e.g. behind 2FA) the session.
4. A rejection redirects to `route(config('sso-google.login_route'))` with a
   single generic flashed error on `email` — deliberately not distinguishing
   "no such user" from "wrong hosted domain" from "Google returned an
   error", so the message never confirms or denies which emails exist.

Two events fire along the way (`Inb\SsoGoogle\Events\SsoLoginSucceeded` /
`SsoLoginRejected`) if you want to log or audit login attempts — neither is
required for the flow to work.

## Installation

```json
// composer.json
"repositories": [
    {
        "type": "vcs",
        "url": "https://github.com/inb-team/sso-google"
    }
]
```

```bash
composer require inb/sso-google
```

If `laravel/socialite: ^5.0` conflicts with your installed Laravel version,
check this package's own `composer.json` for a version range that fits, or
open an issue.

Laravel's package auto-discovery (`extra.laravel.providers` in the
package's `composer.json`) registers `SsoGoogleServiceProvider`
automatically — nothing to add to `bootstrap/providers.php`.

### 1. Configure a Google OAuth client

Standard Socialite setup, nothing package-specific: create an OAuth 2.0
Client ID in the [Google Cloud Console](https://console.cloud.google.com/apis/credentials)
(type "Web application"), then add a `google` driver entry to
`config/services.php`:

```php
'google' => [
    'client_id' => env('GOOGLE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'redirect' => env('GOOGLE_REDIRECT_URI'),
],
```

and the matching `.env` keys:

```
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"
```

`GOOGLE_REDIRECT_URI` must exactly match an authorized redirect URI
registered on the OAuth client — including scheme. Google requires
`https://` for any hostname other than exactly `localhost`, and rejects
`*.localhost` domains outright — for local development against a domain
Google won't accept directly, point a second, real-looking hostname at
your local stack (e.g. via `/etc/hosts` and your local reverse proxy) and
register that instead.

### 2. Implement `ResolvesSsoUser`

The only required decision: given a successfully authenticated Google
account, who does it map to, and are they allowed in?

```php
<?php

namespace App\Services\Sso;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Inb\SsoGoogle\Contracts\ResolvesSsoUser;
use Laravel\Socialite\Contracts\User as SocialiteUser;

class GoogleUserResolver implements ResolvesSsoUser
{
    public function resolve(SocialiteUser $googleUser): ?Authenticatable
    {
        $email = $googleUser->getEmail();

        if (! $email) {
            return null;
        }

        return User::where('email', $email)->first();
    }
}
```

This example matches by email with no auto-provisioning, on the
assumption that accounts are created some other way (an admin panel,
an invite flow, a sync job) and Google is just how people who already
have an account sign in. Your own implementation is free to add domain
checks, active/disabled-account checks, or auto-create a user here — the
package doesn't care, as long as you return either a matched
`Authenticatable` or `null`.

### 3. Implement `CompletesSsoLogin`

The only other required decision: given a resolved, allowed user, how does
the application actually log them in? This is where any 2FA/passkey/session
logic specific to your own auth stack lives — the package never calls
`Auth::login()` itself.

The simplest possible implementation, with no second factor:

```php
<?php

namespace App\Services\Sso;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inb\SsoGoogle\Contracts\CompletesSsoLogin;

class GoogleLoginCompleter implements CompletesSsoLogin
{
    public function complete(Request $request, Authenticatable $user): RedirectResponse
    {
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }
}
```

**Advanced: cooperating with an existing two-factor flow.** If your
application already uses [Laravel Fortify](https://laravel.com/docs/fortify)
for two-factor authentication, a Google login can hand a 2FA-enabled user
off to Fortify's *existing* challenge screen instead of building a separate
one, by replicating what Fortify's own
`RedirectIfTwoFactorAuthenticatable::twoFactorChallengeResponse()` does —
same session keys, same route:

```php
<?php

namespace App\Services\Sso;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inb\SsoGoogle\Contracts\CompletesSsoLogin;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;

class GoogleLoginCompleter implements CompletesSsoLogin
{
    public function complete(Request $request, Authenticatable $user): RedirectResponse
    {
        if ($user instanceof User && $this->hasConfirmedTwoFactor($user)) {
            $request->session()->put([
                'login.id' => $user->getAuthIdentifier(),
                'login.remember' => true,
            ]);

            TwoFactorAuthenticationChallenged::dispatch($user);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    private function hasConfirmedTwoFactor(User $user): bool
    {
        return $user->two_factor_secret !== null && $user->two_factor_confirmed_at !== null;
    }
}
```

One thing worth calling out if you reuse this pattern: the `instanceof User`
check happens *inline in the `if` condition*, not inside a separate
boolean-returning helper called with the unnarrowed `Authenticatable
$user`. PHPStan/Larastan only narrows `$user`'s type within the branch
where the `instanceof` check itself occurred — a helper method doing the
check internally would still type-check as `bool`, but the narrowing
wouldn't propagate back to the caller, and the later
`TwoFactorAuthenticationChallenged::dispatch($user)` — which expects the
concrete `User` model, not the `Authenticatable` interface — would fail
static analysis.

### 4. Bind both contracts

In `AppServiceProvider::register()` (or any provider that boots early
enough):

```php
use Inb\SsoGoogle\Contracts\CompletesSsoLogin;
use Inb\SsoGoogle\Contracts\ResolvesSsoUser;

$this->app->bind(ResolvesSsoUser::class, GoogleUserResolver::class);
$this->app->bind(CompletesSsoLogin::class, GoogleLoginCompleter::class);
```

There is no default binding for either contract — if you require the
package but skip this step, you get a `BindingResolutionException` the
first time someone hits the callback route, not a silently-permissive
fallback.

### 5. Point rejections at your login screen (optional)

The package's own default sends a rejected login back to Fortify's own
`login`-named route. If your application's real login screen uses a
different route name, override just that one key in your **own**
`config/sso-google.php`; Laravel's `mergeConfigFrom` (called by
`SsoGoogleServiceProvider::register()`) merges it over the package's
defaults, so only the keys you actually set get overridden:

```php
<?php
// config/sso-google.php (your application, not the package's own copy)

return [
    'login_route' => 'your-login-route-name',
];
```

### 6. Add the button

A plain link, not a data-bound action — this is a full-page navigation into
an OAuth redirect, not an API call:

```html
<a href="/auth/google/redirect">Continue with Google</a>
```

If your login screen is a closed-source vendor component you can't edit
directly (a third-party admin panel package, for example), render the
button as a sibling of that component's mount point instead of inside it —
whatever framework you're on typically replaces the *contents* of its
mount element when it boots, which would wipe out anything placed inside.

## Configuration reference

| Key | Default | Meaning |
|---|---|---|
| `sso-google.allowed_hd` | `env('SSO_GOOGLE_ALLOWED_HD') ?: null` | When set, only Google accounts whose `hd` claim matches this value may log in. `?:` (not a bare `env()` call) matters: a real `.env` with the key present-but-empty resolves to `''`, not `null`, unless normalized. |
| `sso-google.scopes` | `['openid', 'profile', 'email']` | Passed to `Socialite::driver('google')->scopes(...)`. |
| `sso-google.login_route` | `'login'` | Route name a rejected login redirects back to. Override in your own `config/sso-google.php`. |

## Routes

| Name | Method | Path | Purpose |
|---|---|---|---|
| `sso-google.redirect` | GET | `/auth/google/redirect` | Sends the browser to Google. |
| `sso-google.callback` | GET | `/auth/google/callback` | Google's redirect target; resolves the user and hands off to `CompletesSsoLogin`. |

Both are registered under the `web` middleware group by the package itself
(`routes/sso-google.php`) — nothing to add to your own route files.

## Events

- `Inb\SsoGoogle\Events\SsoLoginSucceeded(Authenticatable $user, SocialiteUser $googleUser)`
  — dispatched as soon as `ResolvesSsoUser` matches a user, *before*
  `CompletesSsoLogin` runs. This marks that the Google leg succeeded and
  matched a local user — it does not by itself imply a fully established
  app session (a 2FA-pending `CompletesSsoLogin` implementation hasn't
  called `Auth::login()` yet when this fires).
- `Inb\SsoGoogle\Events\SsoLoginRejected(string $email, string $reason)` —
  `$reason` is one of `'google_error'`, `'hd_mismatch'`, `'user_not_found'`
  (internal bookkeeping values, not shown to the user — the flashed error
  message is always the same generic string regardless of which fired).

## Testing

Use Socialite's own `Socialite::fake('google', $user)` testing helper
(check the installed version's `src/Testing/{SocialiteFake,FakeProvider}.php`
if anything here seems out of date) rather than manually mocking the
`Provider` contract:

```php
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

$googleUser = (new SocialiteUser())
    ->setRaw(['hd' => 'example.com'])
    ->map(['id' => '123', 'email' => 'staff@example.com', 'name' => 'Test User']);

Socialite::fake('google', $googleUser);

$this->get(route('sso-google.callback'));
```

`$user` may also be a `Closure` — useful for simulating `user()` throwing
(the `google_error` rejection path):

```php
Socialite::fake('google', function () {
    throw new \Exception('invalid state');
});
```

**One real gotcha:** `Socialite::fake()` only works cleanly for a route
that calls `->user()` directly with no chaining, like `callback()` does.
`redirect()` calls `->scopes(...)->redirect()` — `FakeProvider`'s `__call`
forwards any method it doesn't implement itself (like `scopes()`) to the
*real* underlying provider, which returns itself (not the fake), silently
breaking the fake for anything chained after it. Testing the redirect
route for real Google-bound behavior means setting real-looking
`services.google.*` config in the test and asserting against the actual
constructed Google authorize URL instead of using the fake.

Scenarios worth covering in your own test suite: a matched user, a matched
user with 2FA pending (if applicable), an unmatched email, a mismatched
hosted domain (if `allowed_hd` is set), and Google itself returning an
error.

### Running this package's own test suite

The package ships its own `orchestra/testbench`-based PHPUnit suite,
independent of any consuming application — useful if you're contributing to
the package itself rather than integrating it:

```bash
composer install
composer test
```

`tests/TestCase.php` boots a minimal Testbench application with fake
`ResolvesSsoUser`/`CompletesSsoLogin` bindings per test, so these tests don't
depend on any host application's `User` model or auth stack. CI runs the
same suite on every push via `.github/workflows/tests.yml`.

## License

MIT — see [LICENSE](LICENSE).
