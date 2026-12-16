<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ManagesChat;
use App\Http\Controllers\Controller;
use App\Http\Requests\ClearChatRequest;
use App\Http\Requests\StoreChatMessageRequest;
use App\Http\Resources\ChatMessageResource;
use App\Http\Resources\ChatUnreadResource;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The people's side of the project's one chat: every member reads all of it
 * and posts under their own name; each has their own unread count. Who may see
 * the project is `project.visible` (404 otherwise); an archived project takes
 * no new message (`project.writable`).
 */
class ChatController extends Controller
{
    use ManagesChat;

    /**
     * The whole chat, oldest first; it becomes read by the viewer.
     */
    public function index(Request $request, Project $project): JsonResponse
    {
        return ChatMessageResource::collection($this->readAsPerson($project, $this->actor($request)))->response();
    }

    /**
     * How many messages are new to the viewer: the header's pill.
     */
    public function unread(Request $request, Project $project): JsonResponse
    {
        return (new ChatUnreadResource($this->unreadFor($project, $this->actor($request))))->response();
    }

    public function store(StoreChatMessageRequest $request, Project $project): JsonResponse
    {
        $message = $this->postAsPerson($request, $project, $this->actor($request));

        return (new ChatMessageResource($message))->response()->setStatusCode(201);
    }

    /**
     * Clear the chat up to and including a message, for everyone and for good.
     * A product owner or an admin only; agents have no route here.
     */
    public function destroy(ClearChatRequest $request, Project $project): Response
    {
        $this->clearThrough($project, $request->integer('through'));

        return response()->noContent();
    }
}
