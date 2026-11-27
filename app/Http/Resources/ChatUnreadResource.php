<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * How many of a project's chat messages are new to the viewer: the header's
 * pill on the chat icon.
 */
class ChatUnreadResource extends JsonResource
{
    public function __construct(private readonly int $unread)
    {
        parent::__construct($unread);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['unread' => $this->unread];
    }
}
