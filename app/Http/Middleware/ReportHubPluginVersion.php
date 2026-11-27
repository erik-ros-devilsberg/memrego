<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Names the hub plugin version this server ships with on every API response
 * (`X-Hub-Plugin-Version`, config `hub.plugin_version`), so an older CLI warns
 * and names the update command. Global middleware, so a 401 or a 404 for a
 * path the API no longer has carries it too: that is when it matters.
 */
class ReportHubPluginVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $version = config('hub.plugin_version');
        if ($request->is('api/*') && is_string($version)) {
            $response->headers->set('X-Hub-Plugin-Version', $version);
        }

        return $response;
    }
}
