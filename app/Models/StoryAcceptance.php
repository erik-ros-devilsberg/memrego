<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The record of one acceptance: which acceptance criteria and Definition of
 * Done items the product owner ticked, each as `{item, met}` with the item's
 * text at that moment. Written by AcceptStory; it never refuses an accept.
 *
 * @property int|null $accepted_by
 * @property list<array{item: string, met: bool}> $criteria
 * @property list<array{item: string, met: bool}> $definition_of_done
 */
#[Fillable(['user_story_id', 'accepted_by', 'criteria', 'definition_of_done'])]
class StoryAcceptance extends Model
{
    protected function casts(): array
    {
        return [
            'criteria' => 'array',
            'definition_of_done' => 'array',
        ];
    }

    /** @return BelongsTo<UserStory, $this> */
    public function story(): BelongsTo
    {
        return $this->belongsTo(UserStory::class, 'user_story_id');
    }
}
