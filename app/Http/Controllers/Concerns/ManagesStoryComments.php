<?php

namespace App\Http\Controllers\Concerns;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\StoryComment;
use App\Models\UserStory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Story comment reads and writes shared by the human and agent comment
 * controllers. Story comments are the thread between the product owner, the
 * developers and their agents. Seeing and adding follow project visibility,
 * checked by the using controller. A comment is a change to its story: adding
 * one touches it and tells the project, so its comment count moves.
 */
trait ManagesStoryComments
{
    /**
     * Newest first. The story (and its project) is attached to each comment so
     * the policy's delete check does not reload them per row.
     *
     * @return Collection<int, StoryComment>
     */
    protected function commentsFor(Project $project, UserStory $story): Collection
    {
        $story->setRelation('project', $project);

        return $story->comments()
            ->with('author')
            ->latest()
            ->orderByDesc('id')
            ->get()
            ->each(fn (StoryComment $comment) => $comment->setRelation('userStory', $story));
    }

    protected function addComment(Request $request, Project $project, UserStory $story): StoryComment
    {
        // Plain text, trimmed by the global TrimStrings middleware (so a
        // whitespace-only body arrives empty and fails `required`).
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $comment = $story->comments()->create($data + ['user_id' => $this->actor($request)->id]);
        $story->touch();
        ProjectChanged::send($project, $story);

        $story->setRelation('project', $project);

        return $comment->setRelation('userStory', $story)->load('author');
    }
}
