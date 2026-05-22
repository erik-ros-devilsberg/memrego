<?php

use App\Http\Controllers\TwoFactorSetupController;
use App\Http\Middleware\EnsureTwoFactorConfirmed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Root: route based on auth + 2FA state.
Route::get('/', function () {
    if (! Auth::check()) {
        return redirect()->route('login');
    }

    if (Auth::user()->two_factor_confirmed_at === null) {
        return redirect()->route('two-factor.setup');
    }

    return redirect()->route('dashboard');
})->name('home');

Route::middleware('auth')->group(function () {
    Route::get('/two-factor/setup', [TwoFactorSetupController::class, 'show'])->name('two-factor.setup');
    Route::post('/two-factor/setup', [TwoFactorSetupController::class, 'confirm'])->name('two-factor.setup.confirm');
});

Route::middleware(['auth', EnsureTwoFactorConfirmed::class])->group(function () {
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::view('/dashboard/{any}', 'dashboard')->where('any', '.*')->name('dashboard.spa');
});
