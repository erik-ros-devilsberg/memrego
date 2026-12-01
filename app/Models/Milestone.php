<?php

namespace App\Models;

use Database\Factories\MilestoneFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One step on a roadmap: a title, a description and an optional target date,
 * at its position in the roadmap, reached once someone marks it so. Who may
 * write it is who may update its roadmap.
 *
 * @property Carbon|null $target_date
 * @property Carbon|null $reached_at
 * @property-read Roadmap $roadmap
 */
#[Fillable(['roadmap_id', 'position', 'title', 'description', 'target_date', 'reached_at'])]
class Milestone extends Model
{
    /** @use HasFactory<MilestoneFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'target_date' => 'date:Y-m-d',
            'reached_at' => 'datetime',
        ];
    }

    /** @return HasMany<MilestoneComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(MilestoneComment::class);
    }

    /** @return BelongsTo<Roadmap, $this> */
    public function roadmap(): BelongsTo
    {
        return $this->belongsTo(Roadmap::class);
    }
}
