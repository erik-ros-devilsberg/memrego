<?php

use App\Http\Middleware\EnsureAuthMechanism;
use App\Http\Middleware\EnsureProjectScope;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA auth: requests from a configured stateful domain
        // (the dashboard subdomain) are treated as session-cookie authed and
        // get CSRF protection; everything else falls back to token auth.
        $middleware->statefulApi();

        $middleware->alias([
            'project.scope' => EnsureProjectScope::class,
            'authvia' => EnsureAuthMechanism::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
