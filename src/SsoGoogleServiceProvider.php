<?php

namespace Inb\SsoGoogle;

use Illuminate\Support\ServiceProvider;

class SsoGoogleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/sso-google.php', 'sso-google');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/sso-google.php');
    }
}
