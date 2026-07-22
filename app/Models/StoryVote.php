<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single up or down vote by one member on one user story. The direction is
 * stored as a signed value (1 up, -1 down) so up/down counts are plain SUM/COUNT
 * aggregates; the unique (story, user) index makes a re-vote replace the prior
 * one. Votes are human-only — the vote routes live on the session surface, so an
 * agent token never reaches them.
 */
#[Fillable(['user_story_id', 'user_id', 'value'])]
class StoryVote extends Model
{
    public const UP = 1;

    public const DOWN = -1;

    protected function casts(): array
    {
        return [
            'value' => 'integer',
        ];
    }

    public function userStory(): BelongsTo
    {
        return $this->belongsTo(UserStory::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The stored value as the up/down vocabulary the API and SPA speak.
     */
    public function direction(): string
    {
        return $this->value === self::UP ? 'up' : 'down';
    }
}
