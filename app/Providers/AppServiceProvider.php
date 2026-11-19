<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The agent API, per token: a runaway agent is stopped without touching
        // its human's other tokens.
        RateLimiter::for('agent', function (Request $request) {
            $token = $request->user()?->currentAccessToken();
            $key = $token instanceof PersonalAccessToken ? 'token:'.$token->id : 'ip:'.$request->ip();

            return Limit::perMinute((int) config('sanctum.agent_rate_limit'))->by($key);
        });
    }
}
