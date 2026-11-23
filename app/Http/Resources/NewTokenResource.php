<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Laravel\Sanctum\NewAccessToken;

/**
 * A token just minted: its row plus the plaintext, shown exactly once, here,
 * and never stored.
 */
class NewTokenResource extends TokenResource
{
    public function __construct(private readonly NewAccessToken $new)
    {
        parent::__construct($new->accessToken->loadMissing('tokenable'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + ['plain_text_token' => $this->new->plainTextToken];
    }
}
