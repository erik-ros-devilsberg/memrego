<?php

namespace App\Models;

use App\Observers\LiveObserver;
use Database\Factories\SubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A raw intake request — a feature wish or bug report — filed by a project
 * member. Kept deliberately separate from the curated user-story backlog: a
 * submission is never a backlog item. It is filed as `new`; the product owner
 * triages it (attach a story, decline), and from then on its status follows the
 * attached story.
 */
#[ObservedBy(LiveObserver::class)]
#[Fillable(['project_id', 'user_id', 'user_story_id', 'type', 'title', 'body', 'status', 'decline_reason'])]
class Submission extends Model
{
    /** @use HasFactory<SubmissionFactory> */
    use HasFactory;

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The user story that covers this request, or null when it has not been
     * triaged (or the covering story was deleted outright).
     */
    public function userStory(): BelongsTo
    {
        return $this->belongsTo(UserStory::class);
    }

    /**
     * Bring the requests attached to these stories in line with them: `done`
     * while the story is done, `promoted` otherwise. Call it after any change to
     * a story's status, including mass updates that skip model events.
     *
     * @param  iterable<int>  $storyIds
     */
    public static function followStories(iterable $storyIds): void
    {
        $storyIds = collect($storyIds)->unique()->values();
        if ($storyIds->isEmpty()) {
            return;
        }

        $done = UserStory::whereIn('id', $storyIds)->where('status', UserStoryStatus::DONE)->pluck('id');

        static::whereIn('user_story_id', $done)->update(['status' => SubmissionStatus::DONE]);
        static::whereIn('user_story_id', $storyIds->diff($done))->update(['status' => SubmissionStatus::PROMOTED]);
    }

    /**
     * The queue filters shared by both index endpoints: `status`, `type`, and
     * `q` (a case-insensitive match on title or body; `%` and `_` are literal).
     * Empty values are ignored. Visibility (own requests only for non-owners) is
     * applied by the caller, and nothing here widens it.
     *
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
