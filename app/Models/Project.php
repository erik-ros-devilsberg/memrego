<?php

namespace App\Models;

use App\Models\Concerns\FreshOrFail;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property list<string> $definition_of_done
 * @property-read Pivot&object{role: string} $pivot Present when read through a user's `projects()`.
 */
#[Fillable(['slug', 'name', 'description', 'status', 'goals', 'priorities', 'definition_of_done', 'module_tags'])]
class Project extends Model
{
    use FreshOrFail;

    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /**
     * A new project starts with an empty Definition of Done. `config` is an
     * inert legacy column (NOT NULL, no default): nothing reads or writes it.
     */
    protected $attributes = [
        'config' => '{}',
        'definition_of_done' => '[]',
        'module_tags' => '[]',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected function casts(): array
    {
        return [
            'definition_of_done' => 'array',
            'module_tags' => 'array',
        ];
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /** @return HasMany<UserStory, $this> */
    public function stories(): HasMany
    {
        return $this->hasMany(UserStory::class);
    }

    /** @return HasMany<Sprint, $this> */
    public function sprints(): HasMany
    {
        return $this->hasMany(Sprint::class);
    }

    /** @return HasMany<Submission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /** @return HasMany<Repository, $this> */
    public function repositories(): HasMany
    {
        return $this->hasMany(Repository::class)->orderBy('name');
    }

    /** @return HasManyThrough<WorkPackage, Sprint, $this> */
    public function workPackages(): HasManyThrough
    {
        return $this->hasManyThrough(WorkPackage::class, Sprint::class);
    }

    /** @return HasMany<Roadmap, $this> */
    public function roadmaps(): HasMany
    {
        return $this->hasMany(Roadmap::class);
    }

    /** @return HasManyThrough<Milestone, Roadmap, $this> */
    public function milestones(): HasManyThrough
    {
        return $this->hasManyThrough(Milestone::class, Roadmap::class);
    }

    /**
     * The numbers on a project's overview card (ProjectResource `counts` and
     * `work`), batched so the index costs a fixed number of queries.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeWithCounts(Builder $query): void
    {
        $query->with('repositories')->withCount($this->cardCounts());
    }

    /**
     * The single-model equivalent of {@see scopeWithCounts}.
     */
    public function loadCounts(): static
    {
        return $this->load('repositories')->loadCount($this->cardCounts());
    }

    /**
     * Active requests, stories and sprints, and the work of the running sprints
     * (in progress or in review): what is live counts, what is finished or
     * waiting does not.
     *
     * @return array<int|string, mixed>
     */
    private function cardCounts(): array
    {
        $running = fn ($q) => $q->whereIn('sprints.status', [SprintStatus::IN_PROGRESS, SprintStatus::REVIEW]);

        return [
            'submissions as active_requests_count' => fn ($q) => $q->whereIn('status', [SubmissionStatus::NEW, SubmissionStatus::PROMOTED]),
            'stories as active_stories_count' => fn ($q) => $q->whereIn('status', UserStoryStatus::active()),
            'sprints as active_sprints_count' => fn ($q) => $q->whereIn('status', [SprintStatus::IN_PROGRESS, SprintStatus::REVIEW]),
            'workPackages as work_total_count' => $running,
            'workPackages as work_done_count' => fn ($q) => $running($q)->where('work_packages.status', WorkPackageStatus::DONE),
            'workPackages as work_in_progress_count' => fn ($q) => $running($q)->where('work_packages.status', WorkPackageStatus::IN_PROGRESS),
        ];
    }

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }

    /**
     * The given user's pivot role on this project, or null if they are not a
     * member. Drives the read-only-vs-editable context shown in the SPA.
     */
    public function roleFor(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        return $user->roleOn($this);
    }
}
