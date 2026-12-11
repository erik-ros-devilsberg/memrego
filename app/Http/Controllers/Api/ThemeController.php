<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateThemeRequest;
use App\Http\Resources\WhoamiResource;
use Illuminate\Http\JsonResponse;

/**
 * The signed-in person's theme, saved on their account so every device shows
 * it. Answers the whoami shape, which the SPA holds as its user.
 */
class ThemeController extends Controller
{
    public function update(UpdateThemeRequest $request): JsonResponse
    {
        $user = $this->actor($request);
        $user->forceFill(['theme' => $request->validated('theme')])->save();

        return (new WhoamiResource($user))->response();
    }
}
