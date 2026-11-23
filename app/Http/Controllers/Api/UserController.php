<?php

namespace App\Http\Controllers\Api;

use App\Events\ProjectChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\DestroyUserRequest;
use App\Models\User;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    /**
     * Every account, by name, for the admin's users page: who they are and how
     * many projects they are on, never a secret. `can.delete` is false on the
     * last admin, whom `destroy` refuses.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $users = User::withCount('projects')->orderBy('name')->get();
        $lastAdmin = $users->where('is_admin', true)->count() === 1;

        return response()->json(['data' => $users->map(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_admin' => $user->is_admin,
            'projects_count' => $user->projects_count,
            'created_at' => $user->created_at,
            'can' => [
                'delete' => $this->actor($request)->can('delete', $user) && ! ($user->is_admin && $lastAdmin),
            ],
        ])]);
    }

    /**
     * Delete an account (an admin any, a user their own). The cleanup is done
     * here, in the open: every work package they hold is let go through the
     * model (unfinished ones back to the pool, open and unassigned; done ones
     * keep their record without an owner), their tokens are revoked, and each
     * of their projects is told. The last admin cannot be deleted. What they wrote stays: the foreign keys null
     * the author, and their votes and memberships go with the account. A
     * project may be left without a product owner; an admin assigns a new one.
     */
    public function destroy(DestroyUserRequest $request, User $user): Response
    {
        $this->authorize('delete', $user);

        // Someone must be left to run the hub: the last admin stays.
        if ($user->is_admin && User::where('is_admin', true)->count() === 1) {
            throw ValidationException::withMessages(['user' => 'The last admin cannot be deleted.']);
        }

        DB::transaction(function () use ($request, $user) {
            $projects = $user->projects()->get();
            $released = $this->letGoOfWork($user);

            $tokens = $user->tokens()->get();
            $tokens->each->delete();
            $user->delete();
            // Only the id: the account's name and email are gone with it.
            Audit::record($request, 'user.deleted', $user, ['tokens_revoked' => $tokens->count()]);

            foreach ($projects as $project) {
                $project->touch();
                ProjectChanged::send($project, $project, $released->filter(fn (WorkPackage $wp) => $wp->sprint->project_id === $project->id));
            }
        });

        // Deleting your own account signs you out, as Fortify's logout does.
        if ($this->actor($request)->is($user)) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return response()->noContent();
    }

    /**
     * Every work package the user holds, unassigned through the model: an
     * unfinished one goes back to the pool (open), a done one stays done.
     *
     * @return Collection<int, WorkPackage>
     */
    private function letGoOfWork(User $user): Collection
    {
        return WorkPackage::with('sprint')->where('assignee_id', $user->id)->orderBy('id')->get()
            ->each(fn (WorkPackage $workPackage) => $workPackage->update($workPackage->status === WorkPackageStatus::DONE
                ? ['assignee_id' => null]
                : ['assignee_id' => null, 'status' => WorkPackageStatus::OPEN]));
    }
}
