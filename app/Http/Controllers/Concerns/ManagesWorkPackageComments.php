<?php

namespace App\Http\Controllers\Concerns;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\WorkPackage;
use App\Models\WorkPackageComment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Work package comment reads and writes shared by the human and agent comment
 * controllers. Whoever sees the sprint reads them; WorkPackagePolicy::comment
 * adds them. A comment is a change to its work package: adding or deleting one
 * touches it and tells the project. The using class must provide `authorize()`.
 */
trait ManagesWorkPackageComments
{
    /**
     * Oldest first, as a conversation reads, with the work package attached so
     * the delete check does not reload it per row.
     *
     * @return Collection<int, WorkPackageComment>
     */
    protected function commentsFor(Project $project, Sprint $sprint, WorkPackage $workPackage): Collection
    {
        $this->authorize('viewSprints', [Sprint::class, $project]);
        $this->withSprint($project, $sprint, $workPackage);

        return $workPackage->comments()
            ->with('author')
            ->oldest()
            ->orderBy('id')
            ->get()
            ->each(fn (WorkPackageComment $comment) => $comment->setRelation('workPackage', $workPackage));
    }

    protected function addComment(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): WorkPackageComment
    {
        $this->withSprint($project, $sprint, $workPackage);
        $this->authorize('comment', $workPackage);

        // Plain text, trimmed by the global TrimStrings middleware (so a
        // whitespace-only body arrives empty and fails `required`).
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $comment = $workPackage->comments()->create($data + ['user_id' => $this->actor($request)->id]);
        $workPackage->touch();
        ProjectChanged::send($project, $workPackage);

        return $comment->setRelation('workPackage', $workPackage)->load('author');
    }

    protected function deleteComment(Project $project, Sprint $sprint, WorkPackage $workPackage, WorkPackageComment $comment): void
    {
        $this->withSprint($project, $sprint, $workPackage);
        $comment->setRelation('workPackage', $workPackage);
        $this->authorize('delete', $comment);

        $comment->delete();
        $workPackage->touch();
        ProjectChanged::send($project, $workPackage);
    }

    private function withSprint(Project $project, Sprint $sprint, WorkPackage $workPackage): void
    {
        $sprint->setRelation('project', $project);
        $workPackage->setRelation('sprint', $sprint);
    }
}
