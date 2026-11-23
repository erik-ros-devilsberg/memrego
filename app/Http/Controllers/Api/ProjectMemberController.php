<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectMemberRequest;
use App\Http\Requests\UpdateProjectMemberRequest;
use App\Http\Resources\MemberResource;
use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\User;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use App\Notifications\ProjectInvitation;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Manage the humans on a project and their pivot roles — the first UI surface
 * for the `project_user` pivot. Admins have unrestricted reach; a product-owner
 * runs their own team of developers and stakeholders (never another owner).
 */
class ProjectMemberController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->authorize('viewMembers', $project);

        $members = $project->users()->orderBy('name')->get();

        return response()->json([
            'data' => MemberResource::collection($members),
            'meta' => [
                // Drive the editable-vs-read-only tab and the role picker without
                // the SPA re-deriving the rules.
                'can_manage' => $this->actor($request)->can('manageMembers', $project),
                'assignable_roles' => ProjectRole::assignableBy($this->actor($request), $project),
            ],
        ]);
    }

    public function store(StoreProjectMemberRequest $request, Project $project): JsonResponse
    {
        $this->authorize('manageMembers', $project);
        // A product-owner cannot grant product-owner — 403 on the role itself,
        // checked before any user is created so a refused invite leaves nothing behind.
        $this->authorize('assignRole', [$project, $request->input('role')]);

        // Invite by email: attach an existing user, or create a passwordless
        // account for someone new (they set a password via forgot-password).
        // Addresses are stored lowercased: one person is one user, whatever the case.
        $email = Str::lower($request->input('email'));
        $user = User::firstOrCreate(
            ['email' => $email],
            ['name' => $request->input('name') ?: Str::before($email, '@'), 'is_admin' => false],
        );

        if ($project->users()->where('users.id', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'That person is already a member of this project.',
            ]);
        }

        $project->users()->attach($user->id, ['role' => $request->input('role')]);
        Audit::record($request, 'member.added', $user, [
            'role' => $request->input('role'),
            'new_account' => $user->wasRecentlyCreated,
        ], $project->id);
        // Its members are part of the project: a new one changes it, for everyone
        // (the newcomer, now a member, fetches it).
        $project->touch();
        ProjectChanged::send($project, $project);

        // Tell them. Someone without a password yet gets a link to set one.
        $token = $user->password === null ? Password::broker()->createToken($user) : null;
        $user->notify(new ProjectInvitation($project, $request->input('role'), $this->actor($request), $token));

        return (new MemberResource($this->member($project, $user->id)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateProjectMemberRequest $request, Project $project, User $user): JsonResponse
    {
        $this->authorize('manageMember', [$project, $user]);
        $this->authorize('assignRole', [$project, $request->input('role')]);

        // Demoting the sole product-owner would leave the project unrunnable.
        if ($this->wouldStrandProject($project, $user, $request->input('role'))) {
            throw ValidationException::withMessages([
                'role' => 'A project must keep at least one product-owner.',
            ]);
        }

        $from = $project->users()->where('users.id', $user->id)->value('project_user.role');
        $project->users()->updateExistingPivot($user->id, ['role' => $request->input('role')]);
        Audit::record($request, 'member.role_changed', $user, [
            'from' => $from,
            'to' => $request->input('role'),
        ], $project->id);
        $project->touch();

        // A stakeholder can't hold or progress work packages, so hand their unfinished
        // work back to the pool rather than leave it stuck on them.
        $released = $request->input('role') === ProjectRole::STAKEHOLDER
            ? $this->releaseUnfinishedWorkPackages($project, $user)
            : [];
        ProjectChanged::send($project, $project, $released);

        return (new MemberResource($this->member($project, $user->id)))->response();
    }

    public function destroy(Request $request, Project $project, User $user): Response
    {
        $this->authorize('manageMember', [$project, $user]);

        // Removing the sole product-owner would leave the project unrunnable.
        if ($this->wouldStrandProject($project, $user, null)) {
            throw ValidationException::withMessages([
                'role' => 'A project must keep at least one product-owner.',
            ]);
        }

        $role = $project->users()->where('users.id', $user->id)->value('project_user.role');
        $project->users()->detach($user->id);
        Audit::record($request, 'member.removed', $user, ['role' => $role], $project->id);
        $project->touch();

        ProjectChanged::send($project, $project, $this->releaseUnfinishedWorkPackages($project, $user));
        ProjectChanged::sendRemoved($project, $user);

        return response()->noContent();
    }

    /**
     * Hand the user's unfinished work packages on this project back to the pool (open,
     * unassigned); done work packages keep the assignee as a record of who did them.
     * Each is saved through the model, so the call's notification lists it.
     */
    /**
     * @return Collection<int, WorkPackage>
     */
    private function releaseUnfinishedWorkPackages(Project $project, User $user): Collection
    {
        return WorkPackage::where('assignee_id', $user->id)
            ->where('status', '!=', WorkPackageStatus::DONE)
            ->whereHas('sprint', fn ($q) => $q->where('project_id', $project->id))
            ->get()
            ->each(fn (WorkPackage $workPackage) => $workPackage->update(['assignee_id' => null, 'status' => WorkPackageStatus::OPEN]));
    }

    /**
     * Would changing $user to $newRole (or removing them when $newRole is null)
     * leave the project with zero product-owners?
     */
    private function wouldStrandProject(Project $project, User $user, ?string $newRole): bool
    {
        $currentRole = $project->users()->where('users.id', $user->id)->value('project_user.role');

        if ($currentRole !== ProjectRole::PRODUCT_OWNER || $newRole === ProjectRole::PRODUCT_OWNER) {
            return false; // Not touching an owner, or keeping them an owner.
        }

        $ownerCount = $project->users()->wherePivot('role', ProjectRole::PRODUCT_OWNER)->count();

        return $ownerCount <= 1;
    }

    /**
     * Reload a member through the project relation so the pivot role is present
     * for the resource.
     */
    private function member(Project $project, int $userId): User
    {
        return $project->users()->findOrFail($userId);
    }
}
