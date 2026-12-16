<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProjectTokenRequest;
use App\Http\Resources\TokenResource;
use App\Models\Project;
use App\Models\User;
use App\Support\Audit;
use App\Support\TokenScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The agent tokens on one project: list them, link one of your own, set who
 * sends the sprint to review, and take one off. Creating one is TokenController's.
 */
class ProjectTokenController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->authorize('viewTokens', $project);

        $tokens = $this->tokensForProject($project);

        // Developers/stakeholders see only the tokens they created; owners/admins see all.
        if (! $this->actor($request)->can('manageProjectTokens', $project)) {
            $tokens = $tokens->where('tokenable_id', $this->actor($request)->id)
                ->where('tokenable_type', User::class)
                ->values();
        }

        return TokenResource::collection($tokens)
            ->additional(['meta' => [
                'can_link' => $this->actor($request)->can('createToken', $project),
            ]])
            ->response();
    }

    /**
     * Link one of your own tokens to this project. One already on it stays as it is.
     */
    public function link(Request $request, Project $project, PersonalAccessToken $token): JsonResponse
    {
        $this->authorize('linkToken', [$project, $token]);

        if (TokenScope::add($token, $project)) {
            $this->audit($request, 'token.project_added', $token, $project);
        }

        return (new TokenResource($token->loadMissing('tokenable')))->response();
    }

    /**
     * The token's settings on this project: whether a human developer sends the
     * sprint to review. Its owner's alone, not a product owner's.
     */
    public function update(UpdateProjectTokenRequest $request, Project $project, PersonalAccessToken $token): JsonResponse
    {
        $this->guardTokenOnProject($project, $token);
        $this->authorize('configureToken', [$project, $token]);

        TokenScope::setHumanSendsToReview($token, $project, $request->boolean('human_sends_to_review'));

        return (new TokenResource($token->loadMissing('tokenable')))->response();
    }

    /**
     * Take the token off this project. It keeps working on its other projects;
     * revoking it altogether is TokenController's.
     */
    public function destroy(Request $request, Project $project, PersonalAccessToken $token): Response
    {
        $this->guardTokenOnProject($project, $token);
        $this->authorize('removeToken', [$project, $token]);

        TokenScope::remove($token, $project);
        $this->audit($request, 'token.project_removed', $token, $project);

        return response()->noContent();
    }

    private function audit(Request $request, string $action, PersonalAccessToken $token, Project $project): void
    {
        Audit::record($request, $action, $token, [
            'name' => $token->name,
            'owner_id' => $token->tokenable_id,
        ], $project->id);
    }

    /**
     * The token must belong to this project's scope, else it isn't part of this
     * list — 404 (don't leak tokens from other projects).
     */
    private function guardTokenOnProject(Project $project, PersonalAccessToken $token): void
    {
        if (! TokenScope::covers($token, $project)) {
            abort(404);
        }
    }

    /**
     * The user tokens whose scope names this project.
     *
     * @return Collection<int, PersonalAccessToken>
     */
    private function tokensForProject(Project $project): Collection
    {
        return TokenScope::onProject(PersonalAccessToken::query(), $project)
            ->where('tokenable_type', User::class)
            ->with('tokenable')
            ->latest()
            ->get();
    }
}
