<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Concerns\ManagesChat;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreChatMessageRequest;
use App\Http\Resources\ChatMessageResource;
use App\Models\ChatMessage;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The agent's side of its chat with its human: the chat of this project and the
 * calling token. Each turn the agent reads what its human wrote since its last
 * turn (`?all` for the history) and posts its progress.
 */
class ChatController extends Controller
{
    use ManagesChat;

    public function index(Request $request, Project $project): JsonResponse
    {
        $messages = $this->readChat($project, $this->token($request), ChatMessage::AGENT, $request->boolean('all'));

        return ChatMessageResource::collection($messages)->response();
    }

    public function store(StoreChatMessageRequest $request, Project $project): JsonResponse
    {
        $message = $this->postToChat($request, $project, $this->token($request), ChatMessage::AGENT);

        return (new ChatMessageResource($message))->response()->setStatusCode(201);
    }

    private function token(Request $request): PersonalAccessToken
    {
        $token = $this->actor($request)->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 403);

        return $token;
    }
}
