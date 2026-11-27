<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateColourModeRequest;
use App\Http\Resources\WhoamiResource;
use Illuminate\Http\JsonResponse;

/**
 * The signed-in person's colour mode, saved on their account so every device
 * shows it. Answers the whoami shape, which the SPA holds as its user.
 */
class ColourModeController extends Controller
{
    public function update(UpdateColourModeRequest $request): JsonResponse
    {
        $user = $this->actor($request);
        $user->forceFill(['colour_mode' => $request->validated('colour_mode')])->save();

        return (new WhoamiResource($user))->response();
    }
}
