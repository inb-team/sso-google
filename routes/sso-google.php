<?php

use Illuminate\Support\Facades\Route;
use Inb\SsoGoogle\Http\Controllers\GoogleLoginController;

Route::middleware('web')->group(function (): void {
    Route::get('/auth/google/redirect', [GoogleLoginController::class, 'redirect'])
        ->name('sso-google.redirect');

    Route::get('/auth/google/callback', [GoogleLoginController::class, 'callback'])
        ->name('sso-google.callback');
});
