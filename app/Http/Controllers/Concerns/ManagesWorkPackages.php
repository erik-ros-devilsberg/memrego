<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\Sprint;
use App\Models\User;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Sprint-work package reads and writes shared by the human and agent work package controllers,
 * so both surfaces enforce exactly the same rules. Each method validates,
 * authorises through WorkPackagePolicy, and returns the model; the controller
 * decides the response shape. The using class must provide `authorize()`.
 */
trait ManagesWorkPackages
{
    /**
     * A sprint's work packages in position order, with assignees eager-loaded and the
     * already-bound sprint/project attached, so per-row checks never query.
     *
     * @return Collection<int, WorkPackage>
     */
    protected function workPackagesFor(Project $project, Sprint $sprint): Collection
    {
        $sprint->setRelation('project', $project);

        return $sprint->workPackages()
            ->orderBy('position')
            ->with(['assignee', 'story'])
            ->get()
            ->each(fn (WorkPackage $workPackage) => $workPackage->setRelation('sprint', $sprint));
    }

    /**
     * Append a new work package (open, unassigned) at the end of the sprint.
     */
    protected function createWorkPackage(Request $request, Project $project, Sprint $sprint): WorkPackage
    {
        $sprint->setRelation('project', $project);
        $this->authorize('create', [WorkPackage::class, $sprint]);

        $data = $request->validate([
            'text' => ['required', 'string', 'max:1000'],
            'story' => ['sometimes', 'nullable', 'string'],
        ]);

        $workPackage = $sprint->workPackages()->create([
            'text' => $data['text'],
            'user_story_id' => $this->storyIdFor($sprint, $data['story'] ?? null),
            'position' => (int) $sprint->workPackages()->max('position') + 1,
            'status' => WorkPackageStatus::OPEN,
        ]);

        return $this->withContext($workPackage, $project, $sprint);
    }

    /**
     * Edit the text and/or change the status. Each field is authorised on its
     * own right, and the request is all-or-nothing.
     */
    protected function updateWorkPackage(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): WorkPackage
    {
        $this->withContext($workPackage, $project, $sprint);

        $data = $request->validate([
            'text' => ['sometimes', 'required', 'string', 'max:1000'],
            'status' => ['sometimes', 'required', Rule::in(WorkPackageStatus::all())],
            'story' => ['sometimes', 'nullable', 'string'],
        ]);

        // The text and the story link are edits; the status has its own right.
        if (array_key_exists('text', $data) || array_key_exists('story', $data) || ! array_key_exists('status', $data)) {
            $this->authorize('update', $workPackage);
        }
        if (array_key_exists('story', $data)) {
            $data['user_story_id'] = $this->storyIdFor($sprint, $data['story']);
            unset($data['story']);
        }
        if (array_key_exists('status', $data)) {
            $this->authorize('changeStatus', $workPackage);

            if ($data['status'] === WorkPackageStatus::IN_PROGRESS && $workPackage->assignee_id === null) {
                throw ValidationException::withMessages([
                    'status' => 'Only an assigned work package can be in progress.',
                ]);
            }
        }

        $workPackage->update($data);

        return $workPackage->load('story');
    }

    /**
     * Set, change or clear the assignee. A change of person resets the work package to
     * `open`; re-assigning the same person is a no-op.
     */
    protected function assignWorkPackage(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): WorkPackage
    {
        $this->withContext($workPackage, $project, $sprint);

        $data = $request->validate([
            'user_id' => ['present', 'nullable', 'integer'],
        ]);

        $target = $data['user_id'] === null ? null : User::find($data['user_id']);
        $this->authorize('assign', [$workPackage, $target]);

        if ($data['user_id'] !== null && ! $this->canHoldWorkPackages($target, $project)) {
            throw ValidationException::withMessages([
                'user_id' => 'Only a developer or product-owner of this project can be assigned. An admin needs one of those roles on the project too.',
            ]);
        }

        if ($workPackage->assignee_id !== $target?->id) {
            // Compare-and-set: the write only lands if the assignee is still the
            // one this request authorised against. Parallel claims are the point
            // of work packages, so a loser must be told rather than silently overwrite.
            $changed = WorkPackage::whereKey($workPackage->id)
                ->where(fn ($q) => $workPackage->assignee_id === null
                    ? $q->whereNull('assignee_id')
                    : $q->where('assignee_id', $workPackage->assignee_id))
                ->update([
                    'assignee_id' => $target?->id,
                    'status' => WorkPackageStatus::OPEN,
                    'updated_at' => now(),
                ]);

            if ($changed === 0) {
                abort(409, 'The work package was reassigned by someone else in the meantime. Reload it and try again.');
            }

            $workPackage->refresh();
        }

        return $workPackage->load('assignee');
    }

    /**
     * Resolve a story slug to the id of that story in this sprint; null clears
     * the link. A story outside the sprint (or unknown) is a 422.
     */
    private function storyIdFor(Sprint $sprint, ?string $slug): ?int
    {
        if ($slug === null) {
            return null;
        }

        $id = $sprint->stories()->where('slug', $slug)->value('user_stories.id');
        if ($id === null) {
            throw ValidationException::withMessages([
                'story' => "{$slug} is not a story of this sprint.",
            ]);
        }

        return $id;
    }

    private function canHoldWorkPackages(?User $user, Project $project): bool
    {
        $role = $user?->roleOn($project);

        return $role === ProjectRole::PRODUCT_OWNER || $role === ProjectRole::DEVELOPER;
    }

    /**
     * Attach the bound sprint and project so the policy never reloads them.
     */
    private function withContext(WorkPackage $workPackage, Project $project, Sprint $sprint): WorkPackage
    {
        $sprint->setRelation('project', $project);

        return $workPackage->setRelation('sprint', $sprint);
    }
}
