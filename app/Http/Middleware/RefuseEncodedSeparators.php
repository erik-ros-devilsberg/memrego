<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An API path with an encoded slash or backslash (`%2F`, `%5C`) is a 404,
 * before routing. The router decodes the path before it matches, so
 * `/api/projects/alpha%2Fmembers%2F5` would land on the members route: a
 * crafted value in one segment (a slug from a link) must never reach another
 * endpoint. No slug, id or name the API addresses can hold one (story 102).
 */
class RefuseEncodedSeparators
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/*') && preg_match('/%(2f|5c)/i', $request->getPathInfo()) === 1) {
            abort(404);
        }

        return $next($request);
    }
}
