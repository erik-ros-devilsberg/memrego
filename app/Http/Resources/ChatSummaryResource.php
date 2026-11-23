<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * One of the viewer's chats on a project, by its agent token: the token and
 * how many of the agent's messages are unread.
 *
 * @mixin PersonalAccessToken
 */
class ChatSummaryResource extends JsonResource
{
    public function __construct(PersonalAccessToken $token, private readonly int $unread)
    {
        parent::__construct($token);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token_id' => $this->id,
            'name' => $this->name,
            'unread' => $this->unread,
        ];
    }
}
