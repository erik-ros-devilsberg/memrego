<?php

namespace App\Models;

use App\Observers\LiveObserver;
use App\Observers\SprintReviewObserver;
use Database\Factories\SprintFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy([LiveObserver::class, SprintReviewObserver::class])]
#[Fillable(['project_id', 'slug', 'name', 'goal', 'start_date', 'end_date', 'risks', 'status', 'shaped_by', 'approved_by', 'approved_at', 'closed_by', 'closed_at'])]
class Sprint extends Model
{
    /** @use HasFactory<SprintFactory> */
    use HasFactory;

    /** A story's outcome when its sprint closed (the `sprint_story.outcome` pivot). */
    public const OUTCOME_ACCEPTED = 'accepted';

    public const OUTCOME_RETURNED = 'returned';

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'approved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function stories(): BelongsToMany
    {
        // Pivot is `sprint_story` (not Eloquent's default `sprint_user_story`).
        // `outcome` (accepted | returned) is the close record, null while open.
        return $this->belongsToMany(UserStory::class, 'sprint_story')->withPivot('outcome')->withTimestamps();
    }

    /**
     * The sprint's work packages. Unordered: callers that list them order by position
     * themselves, so grouped aggregates stay valid under ONLY_FULL_GROUP_BY.
     */
    public function workPackages(): HasMany
    {
        return $this->hasMany(WorkPackage::class);
    }

    public function shapedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shaped_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
