<?php

use App\Http\Controllers\TwoFactorSetupController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Root: authenticated users go to the dashboard, everyone else to login.
// POC unblock (story 20): mandatory 2FA enrollment is no longer forced here —
// story 19 will reintroduce an optional 2FA flow.
Route::get('/', function () {
    if (! Auth::check()) {
        return redirect()->route('login');
    }

    return redirect()->route('dashboard');
})->name('home');

Route::middleware('auth')->group(function () {
    Route::get('/two-factor/setup', [TwoFactorSetupController::class, 'show'])->name('two-factor.setup');
    Route::post('/two-factor/setup', [TwoFactorSetupController::class, 'confirm'])->name('two-factor.setup.confirm');
});

// POC unblock (story 20): the EnsureTwoFactorConfirmed gate is removed from the
// dashboard group so unenrolled users aren't locked out. The middleware class is
// kept intact for story 19 to rewire behind an optional 2FA flow.
Route::middleware('auth')->group(function () {
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::view('/dashboard/{any}', 'dashboard')->where('any', '.*')->name('dashboard.spa');
});
