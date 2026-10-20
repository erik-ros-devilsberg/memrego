<?php

namespace App\Models;

use App\Observers\LiveObserver;
use Database\Factories\WorkPackageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One unit of work in a sprint, assignable to a developer or product-owner so a
 * sprint can be worked in parallel, optionally linked to the sprint story it
 * delivers. Assignment, status and link rules live in WorkPackagePolicy and the
 * ManagesWorkPackages trait.
 */
#[ObservedBy(LiveObserver::class)]
#[Fillable(['sprint_id', 'user_story_id', 'position', 'text', 'status', 'assignee_id'])]
class WorkPackage extends Model
{
    /** @use HasFactory<WorkPackageFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }

    public function story(): BelongsTo
    {
        return $this->belongsTo(UserStory::class, 'user_story_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }
}
