<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ManagesChat;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreChatMessageRequest;
use App\Http\Resources\ChatMessageResource;
use App\Http\Resources\ChatSummaryResource;
use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\User;
use App\Support\TokenScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The human's side of their chats with their agents: one per agent token of
 * theirs scoped to the project. A chat is private to the token's owner: a
 * product owner or an admin reaches only their own (404 otherwise).
 */
class ChatController extends Controller
{
    use ManagesChat;

    /**
     * The viewer's chats in the project, in the order the tokens were made, each
     * with how many of the agent's messages the viewer has not read.
     */
    public function index(Request $request, Project $project): JsonResponse
    {
        $tokens = TokenScope::onProject(PersonalAccessToken::query(), $project)
            ->where('tokenable_type', User::class)
            ->where('tokenable_id', $this->actor($request)->id)
            ->orderBy('id')
            ->get();

        $unread = ChatMessage::query()
            ->where('project_id', $project->id)
            ->whereIn('token_id', $tokens->modelKeys())
            ->unreadBy(ChatMessage::HUMAN)
            ->selectRaw('token_id, count(*) as unread')
            ->groupBy('token_id')
            ->pluck('unread', 'token_id');

        return response()->json([
            'data' => $tokens->map(fn (PersonalAccessToken $token) => new ChatSummaryResource($token, (int) ($unread[$token->id] ?? 0)))->values(),
        ]);
    }

    /**
     * The whole chat, oldest first; the agent's messages become read.
     */
    public function messages(Request $request, Project $project, PersonalAccessToken $token): JsonResponse
    {
        $this->guardOwnChat($request, $project, $token);

        return ChatMessageResource::collection($this->readChat($project, $token, ChatMessage::HUMAN))->response();
    }

    public function reply(StoreChatMessageRequest $request, Project $project, PersonalAccessToken $token): JsonResponse
    {
        $this->guardOwnChat($request, $project, $token);

        $message = $this->postToChat($request, $project, $token, ChatMessage::HUMAN);

        return (new ChatMessageResource($message))->response()->setStatusCode(201);
    }

    /**
     * Only the token's owner, and only a token scoped to this project: anything
     * else is a 404 (a chat's existence is not leaked).
     */
    private function guardOwnChat(Request $request, Project $project, PersonalAccessToken $token): void
    {
        $own = $token->tokenable_type === User::class && $token->tokenable_id === $this->actor($request)->id;
        if (! $own || ! TokenScope::covers($token, $project)) {
            abort(404);
        }
    }
}
