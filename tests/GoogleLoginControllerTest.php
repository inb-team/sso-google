<?php

namespace Inb\SsoGoogle\Tests;

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Inb\SsoGoogle\Contracts\CompletesSsoLogin;
use Inb\SsoGoogle\Contracts\ResolvesSsoUser;
use Inb\SsoGoogle\Events\SsoLoginRejected;
use Inb\SsoGoogle\Events\SsoLoginSucceeded;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteConcreteUser;

class GoogleLoginControllerTest extends TestCase
{
    protected function defineWebRoutes($router): void
    {
        $router->get('/login', fn () => 'login-page')->name('login');
    }

    public function test_redirect_route_sends_the_browser_to_google(): void
    {
        // Per the package README's testing notes: Socialite::fake() only works
        // for a route that calls ->user() directly with no chaining, so the
        // redirect route (->scopes(...)->redirect()) is asserted against a
        // real-looking services.google.* config instead of a fake.
        $response = $this->get(route('sso-google.redirect'));

        $response->assertRedirect();
        $this->assertStringContainsString('accounts.google.com', $response->headers->get('Location'));
    }

    public function test_matched_user_is_handed_off_to_completes_sso_login(): void
    {
        $user = new GenericUser(['id' => 1, 'email' => 'staff@example.com']);
        $this->bindResolver(fn (SocialiteUser $googleUser) => $googleUser->getEmail() === 'staff@example.com' ? $user : null);
        $this->bindCompleter(fn () => redirect('/home'));

        Event::fake();
        Socialite::fake('google', $this->fakeGoogleUser('staff@example.com'));

        $response = $this->get(route('sso-google.callback'));

        $response->assertRedirect('/home');
        Event::assertDispatched(SsoLoginSucceeded::class, fn (SsoLoginSucceeded $event) => $event->user === $user);
    }

    public function test_unmatched_email_is_rejected(): void
    {
        $this->bindResolver(fn () => null);

        Event::fake();
        Socialite::fake('google', $this->fakeGoogleUser('nobody@example.com'));

        $response = $this->get(route('sso-google.callback'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        Event::assertDispatched(SsoLoginRejected::class, fn (SsoLoginRejected $event) => $event->reason === 'user_not_found');
    }

    public function test_mismatched_hosted_domain_is_rejected(): void
    {
        config(['sso-google.allowed_hd' => 'example.com']);
        $this->bindResolver(fn () => null);

        Event::fake();
        Socialite::fake('google', $this->fakeGoogleUser('staff@other.example', hd: 'other.example'));

        $response = $this->get(route('sso-google.callback'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        Event::assertDispatched(SsoLoginRejected::class, fn (SsoLoginRejected $event) => $event->reason === 'hd_mismatch');
    }

    public function test_google_error_is_rejected(): void
    {
        $this->bindResolver(fn () => null);

        Event::fake();
        Socialite::fake('google', function () {
            throw new \Exception('invalid state');
        });

        $response = $this->get(route('sso-google.callback'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        Event::assertDispatched(SsoLoginRejected::class, fn (SsoLoginRejected $event) => $event->reason === 'google_error');
    }

    private function bindResolver(\Closure $resolve): void
    {
        $this->app->bind(ResolvesSsoUser::class, fn () => new class($resolve) implements ResolvesSsoUser
        {
            public function __construct(private \Closure $resolve) {}

            public function resolve(SocialiteUser $googleUser): ?Authenticatable
            {
                return ($this->resolve)($googleUser);
            }
        });
    }

    private function bindCompleter(\Closure $complete): void
    {
        $this->app->bind(CompletesSsoLogin::class, fn () => new class($complete) implements CompletesSsoLogin
        {
            public function __construct(private \Closure $complete) {}

            public function complete(Request $request, Authenticatable $user): RedirectResponse
            {
                return ($this->complete)($request, $user);
            }
        });
    }

    private function fakeGoogleUser(string $email, ?string $hd = null): SocialiteConcreteUser
    {
        return (new SocialiteConcreteUser)
            ->setRaw(array_filter(['hd' => $hd]))
            ->map(['id' => '1234567890', 'email' => $email, 'name' => 'Test User']);
    }
}
