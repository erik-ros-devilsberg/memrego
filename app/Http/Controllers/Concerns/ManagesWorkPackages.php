<?php

namespace App\Http\Controllers\Concerns;

use App\Events\ProjectChanged;
use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\Sprint;
use App\Models\User;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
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
     * A sprint's work packages in position order, with assignees, stories and
     * comment counts eager-loaded and the already-bound sprint/project attached,
     * so per-row checks never query.
     *
     * @return Collection<int, WorkPackage>
     */
    protected function workPackagesFor(Project $project, Sprint $sprint): Collection
    {
        $sprint->setRelation('project', $project);

        return $sprint->workPackages()
            ->orderBy('position')
            ->with(['assignee', 'story', 'repository'])
            ->withCount('comments')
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

        $this->takeTextAsTitle($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:1000'],
            'story' => ['sometimes', 'nullable', 'string'],
            // Among several the work package must say which; the only one is the default.
            'repository' => [$project->repositories->count() > 1 ? 'required' : 'sometimes', 'string', Rule::in($project->repositories->pluck('name')->all())],
            ...$this->detailRules($project),
        ]);

        $workPackage = $sprint->workPackages()->create([
            ...Arr::except($data, ['story', 'repository']),
            'user_story_id' => $this->storyIdFor($sprint, $data['story'] ?? null),
            'repository_id' => isset($data['repository'])
                ? $this->repositoryIdFor($project, $data['repository'])
                : ($project->repositories->count() === 1 ? $project->repositories->first()?->id : null),
            'position' => (int) $sprint->workPackages()->max('position') + 1,
            'status' => WorkPackageStatus::OPEN,
        ]);
        $this->withContext($workPackage, $project, $sprint);
        ProjectChanged::send($project, $workPackage);

        return $workPackage;
    }

    /**
     * Edit the details and/or change the status. Each is authorised on its own
     * right, and the request is all-or-nothing. Done needs an assignee: when
     * there is none, the same write names one (`assignee_id`, judged like an
     * assignment), and it stays done.
     */
    protected function updateWorkPackage(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): WorkPackage
    {
        $this->withContext($workPackage, $project, $sprint);

        $this->takeTextAsTitle($request);
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:1000'],
            'status' => ['sometimes', 'required', Rule::in(WorkPackageStatus::all())],
            'story' => ['sometimes', 'nullable', 'string'],
            // It may move to another repository, never to none.
            'repository' => ['sometimes', 'required', 'string', Rule::in($project->repositories->pluck('name')->all())],
            'assignee_id' => ['sometimes', 'integer'],
            ...$this->detailRules($project),
        ]);

        // The details and the story link are edits; the status has its own right.
        $edits = array_diff_key($data, array_flip(['status', 'assignee_id']));
        if ($edits !== [] || ! array_key_exists('status', $data)) {
            $this->authorize('update', $workPackage);
        }
        if (array_key_exists('story', $data)) {
            $data['user_story_id'] = $this->storyIdFor($sprint, $data['story']);
            unset($data['story']);
        }
        if (array_key_exists('repository', $data)) {
            $data['repository_id'] = $this->repositoryIdFor($project, $data['repository']);
            unset($data['repository']);
        }
        if (array_key_exists('assignee_id', $data)) {
            $this->nameWhoDidIt($project, $workPackage, $data);
            // The status right is judged against who will hold it: a developer
            // who names themselves finishes their own work package.
            $workPackage->assignee_id = $data['assignee_id'];
        }
        if (array_key_exists('status', $data)) {
            if ($data['status'] === WorkPackageStatus::DONE && $workPackage->assignee_id === null) {
                throw ValidationException::withMessages([
                    'assignee_id' => 'A done work package names who did it: send assignee_id.',
                ]);
            }
            $this->authorize('changeStatus', $workPackage);

            if ($data['status'] === WorkPackageStatus::IN_PROGRESS && $workPackage->assignee_id === null) {
                throw ValidationException::withMessages([
                    'status' => 'Only an assigned work package can be in progress.',
                ]);
            }
            if ($data['status'] === WorkPackageStatus::IN_PROGRESS && $workPackage->status !== WorkPackageStatus::IN_PROGRESS) {
                $this->refuseUnlessRunning($sprint, 'status');
            }
        }

        $workPackage->update($data);
        ProjectChanged::send($project, $workPackage->load(['story', 'repository']));

        return $workPackage;
    }

    /**
     * Set, change or clear the assignee. A change of person resets the work package to
     * `open`; re-assigning the same person is a no-op. A done work package keeps
     * who did it: nobody claims, hands over or releases it, and only a product
     * owner corrects its assignee, which leaves it done.
     */
    protected function assignWorkPackage(Request $request, Project $project, Sprint $sprint, WorkPackage $workPackage): WorkPackage
    {
        $this->withContext($workPackage, $project, $sprint);

        $data = $request->validate([
            'user_id' => ['present', 'nullable', 'integer'],
        ]);

        $target = $data['user_id'] === null ? null : User::find((int) $data['user_id']);
        $this->authorize('assign', [$workPackage, $target]);
        if ($target !== null && $target->id !== $workPackage->assignee_id) {
            $this->refuseUnlessRunning($sprint, 'user_id');
        }

        $done = $workPackage->status === WorkPackageStatus::DONE;
        if ($done && ($target === null || ! $this->actor($request)->can('reassign', $workPackage))) {
            throw ValidationException::withMessages([
                'user_id' => 'A done work package keeps who did it. Only a product owner corrects its assignee.',
            ]);
        }
        if ($data['user_id'] !== null && ! $this->canHoldWorkPackages($target, $project)) {
            throw ValidationException::withMessages([
                'user_id' => 'Only a developer or product-owner of this project can be assigned. An admin needs one of those roles on the project too.',
            ]);
        }

        if ($workPackage->assignee_id !== $target?->id) {
            // The write only lands if the assignee is still the one this request
            // authorised against: the row is locked and read again in a
            // transaction, then saved through the model. Parallel claims are the
            // point of work packages, so a loser must be told rather than
            // silently overwrite.
            $authorisedAgainst = $workPackage->assignee_id;
            $workPackage = DB::transaction(function () use ($workPackage, $authorisedAgainst, $target, $sprint, $done) {
                $locked = WorkPackage::lockForUpdate()->findOrFail($workPackage->id);
                if ($locked->assignee_id !== $authorisedAgainst) {
                    abort(409, 'The work package was reassigned by someone else in the meantime. Reload it and try again.');
                }

                $locked->setRelation('sprint', $sprint)->update([
                    'assignee_id' => $target?->id,
                    'status' => $done ? WorkPackageStatus::DONE : WorkPackageStatus::OPEN,
                ]);

                return $locked;
            });
            ProjectChanged::send($project, $workPackage);
        }

        return $workPackage->load('assignee');
    }

    private function repositoryIdFor(Project $project, string $name): ?int
    {
        return $project->repositories->firstWhere('name', $name)?->id;
    }

    /**
     * The fields every write may carry besides the title: a markdown
     * description, a checklist of {text, done} items in order, and one of the
     * project's module tags (null clears it).
     *
     * @return array<string, list<mixed>>
     */
    private function detailRules(Project $project): array
    {
        return [
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'checklist' => ['sometimes', 'present', 'array', 'list', 'max:100'],
            'checklist.*.text' => ['required', 'string', 'max:500'],
            'checklist.*.done' => ['required', 'boolean'],
            'module' => ['sometimes', 'nullable', 'string', Rule::in($project->module_tags ?? [])],
        ];
    }

    /**
     * Older hub CLIs send the title as `text`; take it while they are around.
     */
    private function takeTextAsTitle(Request $request): void
    {
        if ($request->has('text') && ! $request->has('title')) {
            $request->merge(['title' => $request->input('text')]);
        }
    }

    /**
     * `assignee_id` on an update names who did the work, so it only comes with
     * `done`. It is judged as an assignment: a developer names only themselves.
     *
     * @param  array<string, mixed>  $data
     */
    /**
     * Work is taken only from a running sprint, for everyone (admins too): a
     * proposed sprint is not approved yet, and review, done and cancelled ones
     * are over. Giving work back (releasing) stays open.
     */
    private function refuseUnlessRunning(Sprint $sprint, string $field): void
    {
        if (! $sprint->isRunning()) {
            throw ValidationException::withMessages([
                $field => "Work is taken only from a running sprint; this one is {$sprint->status}.",
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function nameWhoDidIt(Project $project, WorkPackage $workPackage, array $data): void
    {
        if (($data['status'] ?? null) !== WorkPackageStatus::DONE) {
            throw ValidationException::withMessages([
                'assignee_id' => 'An assignee is named here only when marking the work package done. Use the assignee endpoint otherwise.',
            ]);
        }

        $target = User::find((int) $data['assignee_id']);
        $this->authorize('assign', [$workPackage, $target]);
        if (! $this->canHoldWorkPackages($target, $project)) {
            throw ValidationException::withMessages([
                'assignee_id' => 'Only a developer or product-owner of this project can be assigned. An admin needs one of those roles on the project too.',
            ]);
        }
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
