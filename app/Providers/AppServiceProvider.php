<?php

namespace App\Providers;

use App\Live\LiveChanges;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One collector of live changes per request (the observer and the
        // middleware share it).
        $this->app->singleton(LiveChanges::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
