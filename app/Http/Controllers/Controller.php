<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

abstract class Controller
{
    use AuthorizesRequests;

    /**
     * The signed-in user of a route behind `auth:sanctum`, which always has one.
     */
    protected function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return $user;
    }

    /**
     * Who writes a comment: the person and, from an agent, the agent by its
     * token (`token_id`, and the token's name as `agent_name`, as chat does).
     *
     * @return array{user_id: int, token_id: int|null, agent_name: string|null}
     */
    protected function authorship(Request $request): array
    {
        $user = $this->actor($request);
        $token = $user->currentAccessToken();
        $agent = $token instanceof PersonalAccessToken ? $token : null;

        return ['user_id' => $user->id, 'token_id' => $agent?->id, 'agent_name' => $agent?->name];
    }
}
