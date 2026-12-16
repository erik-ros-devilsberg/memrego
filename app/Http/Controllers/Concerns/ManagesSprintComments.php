<?php

namespace App\Http\Controllers\Concerns;

use App\Events\ProjectChanged;
use App\Http\Requests\CommentRequest;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\SprintComment;
use Illuminate\Database\Eloquent\Collection;

/**
 * Sprint comment reads and writes shared by the human and agent comment
 * controllers: the team's thread about the sprint as a whole. Whoever sees
 * sprints (SprintPolicy::viewSprints) reads and adds. A comment is a change to
 * its sprint: adding one touches it and tells the project. The using class must
 * provide `authorize()`.
 */
trait ManagesSprintComments
{
    /**
     * Newest first, with the sprint (and its project) attached to each comment
     * so the policy's checks do not reload them per row.
     *
     * @return Collection<int, SprintComment>
     */
    protected function commentsFor(Project $project, Sprint $sprint): Collection
    {
        $this->authorize('viewSprints', [Sprint::class, $project]);
        $sprint->setRelation('project', $project);

        return $sprint->comments()
            ->with('author')
            ->latest()
            ->orderByDesc('id')
            ->get()
            ->each(fn (SprintComment $comment) => $comment->setRelation('sprint', $sprint));
    }

    protected function addComment(CommentRequest $request, Project $project, Sprint $sprint): SprintComment
    {
        $this->authorize('viewSprints', [Sprint::class, $project]);
        $data = $request->validated();

        $comment = $sprint->comments()->create($data + $this->authorship($request));
        $this->changed($project, $sprint);

        return $comment->setRelation('sprint', $sprint)->load('author');
    }

    protected function changed(Project $project, Sprint $sprint): void
    {
        $sprint->touch();
        ProjectChanged::send($project, $sprint);
        $sprint->setRelation('project', $project);
    }
}
