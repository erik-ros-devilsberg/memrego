<?php

namespace App\Models;

use Database\Factories\UserStoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'slug', 'title', 'description', 'acceptance_criteria', 'status', 'created_by'])]
class UserStory extends Model
{
    /** @use HasFactory<UserStoryFactory> */
    use HasFactory;

    /** A new story starts with no acceptance criteria. */
    protected $attributes = [
        'acceptance_criteria' => '[]',
    ];

    protected function casts(): array
    {
        return [
            // An ordered list of strings, like the project's Definition of Done.
            'acceptance_criteria' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Every sprint the story was planned into; closed sprints keep the link as
     * history. Pivot is `sprint_story`.
     */
    public function sprints(): BelongsToMany
    {
        return $this->belongsToMany(Sprint::class, 'sprint_story')->withTimestamps();
    }

    public function votes(): HasMany
    {
        return $this->hasMany(StoryVote::class);
    }

    public function workPackages(): HasMany
    {
        return $this->hasMany(WorkPackage::class);
    }

    /**
     * The work packages that deliver this story, each touched: a work package
     * row carries its story's title, so a rename changes them. Called by the
     * story update endpoints when the title changed; returned for them to tell.
     *
     * @return Collection<int, WorkPackage>
     */
    public function touchWorkPackages(): Collection
    {
        return $this->workPackages()->with(['sprint', 'story', 'assignee'])->withCount('comments')->orderBy('id')->get()
            ->each(fn (WorkPackage $workPackage) => $workPackage->touch());
    }

    public function comments(): HasMany
    {
        return $this->hasMany(StoryComment::class);
    }

    /**
     * The intake requests this story answers. Several submissions may point at
     * the same story; deleting the story clears the link but keeps them.
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /**
     * Attach the engagement aggregates a presenter needs, without an N+1 across a
     * list: count sub-queries for up votes, down votes and comments, plus the
     * current user's own vote eager loaded under the `votes` relation. Use on a
     * query building a collection.
     *
     * @param  Builder<UserStory>  $query
     */
    public function scopeWithEngagementFor(Builder $query, int $userId): void
    {
        $query->withCount([
            'votes as up_votes' => fn (Builder $q) => $q->where('value', StoryVote::UP),
            'votes as down_votes' => fn (Builder $q) => $q->where('value', StoryVote::DOWN),
            'comments as comment_count',
        ])->with(['votes' => fn ($q) => $q->where('user_id', $userId)]);
    }

    /**
     * The single-model equivalent of {@see scopeWithEngagementFor} for a
     * route-bound story: hydrates the counts and the viewer's own vote in place.
     */
    public function loadEngagementFor(int $userId): static
    {
        return $this->loadCount([
            'votes as up_votes' => fn (Builder $q) => $q->where('value', StoryVote::UP),
            'votes as down_votes' => fn (Builder $q) => $q->where('value', StoryVote::DOWN),
            'comments as comment_count',
        ])->load(['votes' => fn ($q) => $q->where('user_id', $userId)]);
    }

    /**
     * Everything the story row needs, without an N+1 across a list: the
     * engagement, the creator's name and, for a viewer who sees sprints, the
     * sprints (the row shows the open one, else the latest).
     *
     * @param  Builder<UserStory>  $query
     */
    public function scopeWithRowFor(Builder $query, int $userId, bool $withSprints): void
    {
        $query->withEngagementFor($userId)->with($this->rowRelations($withSprints));
    }

    /**
     * The single-model equivalent of {@see scopeWithRowFor}.
     */
    public function loadRowFor(int $userId, bool $withSprints): static
    {
        return $this->loadEngagementFor($userId)->load($this->rowRelations($withSprints));
    }

    /**
     * @return array<int|string, mixed>
     */
    private function rowRelations(bool $withSprints): array
    {
        $relations = ['creator:id,name'];
        if ($withSprints) {
            $relations['sprints'] = fn ($q) => $q->select('sprints.id', 'sprints.slug', 'sprints.name', 'sprints.status');
        }

        return $relations;
    }

    /**
     * The sprint the row shows, from the loaded sprints: an open one over the
     * closed history, the latest first. Null when the sprints are not loaded.
     */
    public function shownSprint(): ?Sprint
    {
        if (! $this->relationLoaded('sprints')) {
            return null;
        }

        return $this->sprints
            ->sortByDesc(fn (Sprint $sprint) => [in_array($sprint->status, SprintStatus::open(), true), $sprint->id])
            ->first();
    }

    /**
     * The current viewer's vote direction (`up`/`down`) or null, read from the
     * user-constrained `votes` relation that {@see scopeWithEngagementFor} loads.
     */
    public function myVoteDirection(): ?string
    {
        if (! $this->relationLoaded('votes')) {
            return null;
        }

        return $this->votes->first()?->direction();
    }

    /**
     * The index filters shared by the human and agent surfaces: `status` (a
     * status, or `active`) and `q`, a case-insensitive match on title, slug or
     * description with `%` and `_` taken literally. Non-string or empty values
     * are ignored.
     *
     * @param  Builder<UserStory>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeFiltered(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, fn ($value) => is_string($value) && $value !== '');

        if (($filters['status'] ?? null) === UserStoryStatus::ACTIVE) {
            $query->whereIn('status', UserStoryStatus::active());
        } elseif (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['q'])) {
            $like = '%'.addcslashes($filters['q'], '\\%_').'%';
            $query->where(fn (Builder $q) => $q->where('title', 'like', $like)
                ->orWhere('slug', 'like', $like)
                ->orWhere('description', 'like', $like));
        }
    }

    /**
     * Restrict the query to stories on projects the user can access.
     * Admins see everything; others see stories on their attached projects.
     *
     * @param  Builder<UserStory>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->is_admin) {
            return;
        }

        $query->whereHas('project.users', function (Builder $q) use ($user) {
            $q->where('users.id', $user->id);
        });
    }
}
