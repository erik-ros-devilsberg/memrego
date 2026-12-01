<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A plain-text comment by one member on one roadmap. Human-only (session
 * surface). The author may be null once their account is deleted; the comment
 * stays.
 *
 * @property int $id
 * @property int $roadmap_id
 * @property int|null $user_id
 * @property string $body
 * @property Carbon|null $edited_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Roadmap $roadmap
 * @property int|null $token_id the agent token that wrote it; null from a person or once revoked
 * @property string|null $agent_name the agent, by its token's name, when an agent wrote it
 */
#[Fillable(['roadmap_id', 'user_id', 'token_id', 'agent_name', 'body', 'edited_at'])]
class RoadmapComment extends Model
{
    protected function casts(): array
    {
        return [
            'edited_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Roadmap, $this> */
    public function roadmap(): BelongsTo
    {
        return $this->belongsTo(Roadmap::class);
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
