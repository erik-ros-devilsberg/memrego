<?php

namespace App\Models;

use App\Models\Concerns\FreshOrFail;
use Database\Factories\SprintFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property SprintStatus $status
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 * @property-read Project $project
 */
#[Fillable(['project_id', 'slug', 'name', 'goal', 'start_date', 'end_date', 'risks', 'status', 'shaped_by', 'approved_by', 'approved_at', 'closed_by', 'closed_at'])]
class Sprint extends Model
{
    use FreshOrFail;

    /** @use HasFactory<SprintFactory> */
    use HasFactory;

    /** A story's outcome when its sprint closed (the `sprint_story.outcome` pivot). */
    public const OUTCOME_ACCEPTED = 'accepted';

    public const OUTCOME_RETURNED = 'returned';

    protected function casts(): array
    {
        return [
            'status' => SprintStatus::class,
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'approved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsToMany<UserStory, $this> */
    public function stories(): BelongsToMany
    {
        // Pivot is `sprint_story` (not Eloquent's default `sprint_user_story`).
        // `outcome` (accepted | returned) is the close record, null while open.
        return $this->belongsToMany(UserStory::class, 'sprint_story')->withPivot('outcome')->withTimestamps();
    }

    /**
     * The sprint's work packages. Unordered: callers that list them order by position
     * themselves, so grouped aggregates stay valid under ONLY_FULL_GROUP_BY.
     *
     * @return HasMany<WorkPackage, $this>
     */
    public function workPackages(): HasMany
    {
        return $this->hasMany(WorkPackage::class);
    }

    /**
     * Everything the sprint row (SprintResource) reads, batched so a list costs
     * a fixed number of queries.
     *
     * @param  Builder<Sprint>  $query
     */
    public function scopeWithRow(Builder $query): void
    {
        $query->with($this->rowRelations())->withCount($this->rowCounts());
    }

    /**
     * The single-model equivalent of {@see scopeWithRow}.
     */
    public function loadRow(): static
    {
        return $this->load($this->rowRelations())->loadCount($this->rowCounts());
    }

    /**
     * @return array<int|string, mixed>
     */
    private function rowRelations(): array
    {
        return [
            'shapedBy:id,name',
            'closedBy:id,name',
            'stories' => fn ($q) => $q->select('user_stories.id')->orderBy('user_stories.slug'),
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function rowCounts(): array
    {
        return [
            'stories',
            'workPackages',
            'workPackages as work_packages_done_count' => fn ($q) => $q->where('status', WorkPackageStatus::DONE),
            'workPackages as work_packages_in_progress_count' => fn ($q) => $q->where('status', WorkPackageStatus::IN_PROGRESS),
        ];
    }

    /**
     * Work is taken (claimed, assigned, started) only while the sprint runs:
     * the product owner's approval is what starts it.
     */
    public function isRunning(): bool
    {
        return $this->status === SprintStatus::IN_PROGRESS;
    }

    /**
     * Set every linked story to the given status, each through the model. A
     * system move for the sprint actions (approve, cancel): no per-story
     * transition check. Returns the stories whose status changed.
     *
     * @return EloquentCollection<int, UserStory>
     */
    public function moveStoriesTo(UserStoryStatus $status): EloquentCollection
    {
        return $this->stories()->get()
            ->each(fn (UserStory $story) => $story->update(['status' => $status]))
            ->filter(fn (UserStory $story) => $story->wasChanged('status'))
            ->values();
    }

    /** @return BelongsTo<User, $this> */
    public function shapedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shaped_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
