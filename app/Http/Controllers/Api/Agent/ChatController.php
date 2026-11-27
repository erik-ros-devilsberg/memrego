<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Concerns\ManagesChat;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreChatMessageRequest;
use App\Http\Resources\ChatMessageResource;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The agent's side of the project's one chat. Each turn the agent reads what
 * anyone but itself posted since its last read (`?all` for the history) and
 * posts its progress under its own name.
 */
class ChatController extends Controller
{
    use ManagesChat;

    public function index(Request $request, Project $project): JsonResponse
    {
        $messages = $this->readAsAgent($project, $this->token($request), $request->boolean('all'));

        return ChatMessageResource::collection($messages)->response();
    }

    public function store(StoreChatMessageRequest $request, Project $project): JsonResponse
    {
        $message = $this->postAsAgent($request, $project, $this->token($request));

        return (new ChatMessageResource($message))->response()->setStatusCode(201);
    }

    private function token(Request $request): PersonalAccessToken
    {
        $token = $this->actor($request)->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 403);

        return $token;
    }
}
