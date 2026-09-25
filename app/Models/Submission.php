<?php

namespace App\Models;

use Database\Factories\SubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
#[Fillable(['project_id', 'user_id', 'user_story_id', 'type', 'title', 'body', 'status'])]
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

    public function isNew(): bool
    {
        return $this->status === SubmissionStatus::NEW;
    }
}
