<?php

use App\Http\Middleware\EnsureAuthMechanism;
use App\Http\Middleware\EnsureProjectScope;
use App\Http\Middleware\EnsureProjectVisible;
use App\Http\Middleware\EnsureProjectWritable;
use App\Http\Middleware\RefuseEncodedSeparators;
use App\Http\Middleware\ReportHubPluginVersion;
use App\Http\Middleware\SecurityHeaders;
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
    // Live updates: the SPA authorises its private channels at
    // /api/broadcasting/auth, as a session-authed human like the rest of its API.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'prefix' => 'api',
        'middleware' => ['api', 'auth:sanctum', 'authvia:session'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA auth: requests from a configured stateful domain
        // (the dashboard subdomain) are treated as session-cookie authed and
        // get CSRF protection; everything else falls back to token auth.
        $middleware->statefulApi();

        // Security headers (CSP, framing, nosniff, referrer, HSTS) on every
        // response, errors included.
        $middleware->append(SecurityHeaders::class);
        // The hub plugin version on every API response, errors included.
        $middleware->append(ReportHubPluginVersion::class);
        // An encoded slash in an API path never reaches another endpoint.
        $middleware->append(RefuseEncodedSeparators::class);

        $middleware->alias([
            'project.scope' => EnsureProjectScope::class,
            'project.visible' => EnsureProjectVisible::class,
            'project.writable' => EnsureProjectWritable::class,
            'authvia' => EnsureAuthMechanism::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
