<?php

namespace App\Http\Middleware;

use App\Live\LiveChanges;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One API call, at most one notification per user: everything the call
 * changes is collected and sent once it has succeeded (App\Live\LiveChanges).
 */
class LiveChangesPerRequest
{
    public function __construct(private LiveChanges $changes) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->changes->begin();
        $succeeded = false;
        try {
            $response = $next($request);
            $succeeded = $response->isSuccessful();

            return $response;
        } finally {
            $this->changes->finish($succeeded);
        }
    }
}
