<?php

namespace App\Models;

use Database\Factories\UserStoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'slug', 'title', 'description', 'acceptance_criteria', 'status', 'created_by'])]
class UserStory extends Model
{
    /** @use HasFactory<UserStoryFactory> */
    use HasFactory;

    /**
     * A story's requests follow its status (done -> done, else promoted). This
     * covers single-story saves on both surfaces; mass updates skip model events
     * and call Submission::followStories themselves (the sprint cascade).
     */
    protected static function booted(): void
    {
        static::updated(function (UserStory $story) {
            if ($story->wasChanged('status')) {
                Submission::followStories([$story->id]);
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(StoryVote::class);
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
