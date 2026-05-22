<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhoamiController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        $abilities = $token ? ($token->abilities ?? []) : ['session'];

        return response()->json([
            'id' => $user->id,
            'email' => $user->email,
            'name' => $user->name,
            'is_admin' => (bool) $user->is_admin,
            'is_agent' => (bool) $user->is_agent,
            'abilities' => $abilities,
        ]);
    }
}
