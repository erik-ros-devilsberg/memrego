<?php

namespace App\Models;

use Database\Factories\WorkPackageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One unit of work in a sprint, assignable to a developer or product-owner so a
 * sprint can be worked in parallel, optionally linked to the sprint story it
 * delivers. It carries a title, a markdown description, a checklist of
 * {text, done} items, one of its project's module tags and comments. Assignment, status and link rules live in WorkPackagePolicy and the
 * ManagesWorkPackages trait.
 *
 * @property WorkPackageStatus $status
 * @property-read Sprint $sprint
 */
#[Fillable(['sprint_id', 'user_story_id', 'repository_id', 'position', 'title', 'description', 'checklist', 'module', 'status', 'assignee_id'])]
class WorkPackage extends Model
{
    /** @use HasFactory<WorkPackageFactory> */
    use HasFactory;

    // A JSON column takes no default in MariaDB.
    protected $attributes = [
        'checklist' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'status' => WorkPackageStatus::class,
            'position' => 'integer',
            'checklist' => 'array',
        ];
    }

    /** @return BelongsTo<Repository, $this> */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /** @return BelongsTo<Sprint, $this> */
    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }

    /** @return BelongsTo<UserStory, $this> */
    public function story(): BelongsTo
    {
        return $this->belongsTo(UserStory::class, 'user_story_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** @return HasMany<WorkPackageComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(WorkPackageComment::class);
    }
}
