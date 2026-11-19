<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Support\TokenScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class WhoamiController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->actor($request);
        $token = $user->currentAccessToken();

        // An agent authenticates with a personal access token; a human at the
        // dashboard authenticates via the session. Report which, plus the
        // token's abilities when it is an agent.
        $isToken = $token instanceof PersonalAccessToken;

        return response()->json([
            'id' => $user->id,
            'email' => $user->email,
            'name' => $user->name,
            'is_admin' => (bool) $user->is_admin,
            // Two-factor is optional; the SPA offers to set it up when off.
            'two_factor' => $user->two_factor_confirmed_at !== null,
            'auth' => $isToken ? 'token' : 'session',
            'abilities' => $isToken ? ($token->abilities ?? []) : [],
            // The slugs of the projects the token reaches, as they are now.
            'projects' => $isToken
                ? Project::whereIn('id', TokenScope::projectIds($token))->orderBy('slug')->pluck('slug')->all()
                : [],
            // An agent with this on reports its work done and stops; a human
            // developer sends the sprint to review.
            'human_sends_to_review' => $isToken ? (bool) $token->human_sends_to_review : null,
        ]);
    }
}
