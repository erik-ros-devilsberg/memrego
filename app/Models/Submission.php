<?php

namespace App\Models;

use App\Models\Concerns\FreshOrFail;
use Database\Factories\SubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A raw intake request — a feature wish or bug report — filed by a project
 * member. Kept deliberately separate from the curated user-story backlog: a
 * submission is never a backlog item. It is filed as `new`; the product owner
 * triages it (attach a story, decline), and from then on its status follows the
 * attached story.
 *
 * @property-read int|null $up_votes Counted by `scopeWithRowFor`.
 * @property-read int|null $down_votes Counted by `scopeWithRowFor`.
 * @property-read int|null $comment_count Counted by `scopeWithRowFor`.
 * @property-read Project $project
 */
#[Fillable(['project_id', 'user_id', 'user_story_id', 'type', 'title', 'body', 'status', 'decline_reason'])]
class Submission extends Model
{
    use FreshOrFail;

    /** @use HasFactory<SubmissionFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        // One by one, so each image's file goes with it (the cascade alone
        // would leave the files behind).
        static::deleting(fn (Submission $submission) => $submission->images->each->delete());
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The user story that covers this request, or null when it has not been
     * triaged (or the covering story was deleted outright).
     *
     * @return BelongsTo<UserStory, $this>
     */
    public function userStory(): BelongsTo
    {
        return $this->belongsTo(UserStory::class);
    }

    /**
     * Its images, oldest first, kept apart from the body.
     *
     * @return HasMany<SubmissionImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(SubmissionImage::class)->oldest('id');
    }

    /** @return HasMany<SubmissionVote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(SubmissionVote::class);
    }

    /** @return HasMany<SubmissionComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(SubmissionComment::class);
    }

    /**
     * Everything the request row needs, without an N+1 across a list: the
     * covering story, the submitter's name, the images, the vote tally, the
     * comment count and the viewer's own vote (under a user-constrained `votes`
     * relation).
     *
     * @param  Builder<Submission>  $query
     */
    public function scopeWithRowFor(Builder $query, int $userId): void
    {
        $query->with($this->rowRelations($userId))->withCount($this->rowCounts());
    }

    /**
     * The single-model equivalent of {@see scopeWithRowFor}.
     */
    public function loadRowFor(int $userId): static
    {
        return $this->load($this->rowRelations($userId))->loadCount($this->rowCounts());
    }

    /**
     * Whether {@see scopeWithRowFor} / loadRowFor() hydrated this model.
     */
    public function hasRow(): bool
    {
        return array_key_exists('up_votes', $this->getAttributes());
    }

    /**
     * @return array<int|string, mixed>
     */
    private function rowRelations(int $userId): array
    {
        return [
            'userStory', 'submitter:id,name', 'images',
            'votes' => fn ($q) => $q->where('user_id', $userId),
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function rowCounts(): array
    {
        return [
            'votes as up_votes' => fn (Builder $q) => $q->where('value', SubmissionVote::UP),
            'votes as down_votes' => fn (Builder $q) => $q->where('value', SubmissionVote::DOWN),
            'comments as comment_count',
        ];
    }

    /**
     * The current viewer's vote direction (`up`/`down`) or null, read from the
     * user-constrained `votes` relation that {@see scopeWithRowFor} loads.
     */
    public function myVoteDirection(): ?string
    {
        return $this->relationLoaded('votes') ? $this->votes->first()?->direction() : null;
    }

    /**
     * Bring the requests attached to these stories in line with them: `done`
     * while the story is done, `promoted` otherwise. Call it after changing a
     * story's status. Returns the requests that changed, saved one by one, for
     * the call's notification.
     *
     * @param  iterable<int>  $storyIds
     * @return Collection<int, Submission>
     */
    public static function followStories(iterable $storyIds): Collection
    {
        $storyIds = collect($storyIds)->unique()->values();
        if ($storyIds->isEmpty()) {
            return new Collection;
        }

        $done = UserStory::whereIn('id', $storyIds)->where('status', UserStoryStatus::DONE)->pluck('id');

        return static::whereIn('user_story_id', $storyIds)->get()
            ->each(function (Submission $request) use ($done) {
                $request->status = $done->contains($request->user_story_id) ? SubmissionStatus::DONE : SubmissionStatus::PROMOTED;
                $request->save();
            })
            ->filter(fn (Submission $request) => $request->wasChanged('status'))
            ->values();
    }

    /**
     * The queue filters shared by both index endpoints: `status`, `type`, and
     * `q` (a case-insensitive match on title or body; `%` and `_` are literal).
     * Empty values are ignored.
     *
     * @param  Builder<Submission>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeFiltered(Builder $query, array $filters): void
    {
        // Only plain strings count: `?q[]=x` and the like are ignored, not a 500.
        $filters = array_filter($filters, fn ($value) => is_string($value) && $value !== '');

        if (($filters['status'] ?? null) === SubmissionStatus::ACTIVE) {
            $query->whereIn('status', SubmissionStatus::active());
        } elseif (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (isset($filters['q'])) {
            $like = '%'.addcslashes($filters['q'], '\\%_').'%';
            $query->where(fn (Builder $q) => $q->where('title', 'like', $like)->orWhere('body', 'like', $like));
        }
    }

    public function isNew(): bool
    {
        return $this->status === SubmissionStatus::NEW;
    }
}
