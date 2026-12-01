<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A plain-text comment by one member on one request. Members write them on the
 * session surface; agents only read them. The author may be null once their
 * account is deleted; the comment stays.
 *
 * @property-read Submission $submission
 * @property int|null $token_id the agent token that wrote it; null from a person or once revoked
 * @property string|null $agent_name the agent, by its token's name, when an agent wrote it
 */
#[Fillable(['submission_id', 'user_id', 'token_id', 'agent_name', 'body', 'edited_at'])]
class SubmissionComment extends Model
{
    protected function casts(): array
    {
        return [
            'edited_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Submission, $this> */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isEdited(): bool
    {
        return $this->edited_at !== null;
    }
}
