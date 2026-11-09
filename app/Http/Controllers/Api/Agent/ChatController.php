<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Concerns\ManagesChat;
use App\Http\Controllers\Controller;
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
        $this->guardProjectVisible($request, $project);

        $messages = $this->readChat($project, $this->token($request), ChatMessage::AGENT, $request->boolean('all'));

        return response()->json([
            'data' => $messages->map(fn (ChatMessage $message) => $message->present())->values(),
        ]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);

        $message = $this->postToChat($request, $project, $this->token($request), ChatMessage::AGENT);

        return response()->json(['data' => $message->present()], 201);
    }

    private function token(Request $request): PersonalAccessToken
    {
        $token = $this->actor($request)->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 403);

        return $token;
    }

    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
    }
}
