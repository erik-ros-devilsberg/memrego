<?php

namespace App\Http\Resources;

use App\Models\ChatMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One chat message, the same to the human and the agent.
 *
 * @mixin ChatMessage
 */
class ChatMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sender' => $this->sender,
            // The person who wrote it, or the agent's owner; null once deleted.
            'author' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            // The agent, by its token's name, when an agent wrote it.
            'agent' => $this->agent_name,
            'body' => $this->body,
            'created_at' => $this->created_at,
            'read_at' => $this->read_at,
        ];
    }
}
