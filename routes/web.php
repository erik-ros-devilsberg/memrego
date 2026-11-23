<?php

use App\Http\Controllers\SpaController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;

// The whole UI is the SPA. Fortify runs headless (its JSON endpoints); the
// screens are SPA routes served by the one entry below. The auth routes are
// named so Laravel's own redirects and the password-reset email resolve them.
Route::get('/login', SpaController::class)->name('login');
Route::get('/two-factor-challenge', SpaController::class)->name('two-factor.login');
Route::get('/forgot-password', SpaController::class)->name('password.request');
Route::get('/reset-password/{token}', SpaController::class)->name('password.reset');

// Fortify's reset-link endpoint, redefined to add the `mail` limiter: Fortify
// has no limiter setting for it. Same URI and name, so this one wins.
Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
    ->middleware(['guest:'.config('fortify.guard'), 'throttle:mail'])
    ->name('password.email');

// The SPA used to live under /dashboard: old links move to the root. Leading
// slashes and backslashes are stripped, so `/dashboard//evil.example` cannot
// become a redirect to another host.
Route::get('/dashboard/{path?}', fn (?string $path = null) => redirect('/'.ltrim((string) $path, '/\\')))->where('path', '.*');

// Every other GET is an SPA route; the SPA's guard and the API decide access.
// A path with a file extension is a static file the web server should have
// served (favicon, fonts, build assets): it 404s instead of getting the page.
Route::get('/{path?}', SpaController::class)
    ->where('path', '^(?!api/|sanctum/|up$)(?!.*\.[A-Za-z0-9]+$).*')
    ->name('spa');
