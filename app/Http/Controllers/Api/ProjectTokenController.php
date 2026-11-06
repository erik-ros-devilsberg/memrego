<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectTokenRequest;
use App\Http\Resources\TokenResource;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Create, list and revoke the Sanctum agent tokens scoped to one project, from
 * the dashboard instead of the `agent:token` CLI. A token carries a single
 * `project:<slug>` scope and its reach is the owner's live role — so any member
 * may mint one they stay responsible for, while owners/admins oversee them all.
 */
class ProjectTokenController extends Controller
{
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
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
                'can_create' => $this->actor($request)->can('createToken', $project),
            ]])
            ->response();
    }

    public function store(StoreProjectTokenRequest $request, Project $project): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->authorize('createToken', $project);

        // The token is minted on the acting user, so its reach is exactly that
        // human's live role on this project — no elevation.
        $new = $this->actor($request)->createToken($request->input('name'), ["project:{$project->slug}"]);
        $new->accessToken->forceFill(['description' => $request->input('description')])->save();

        // The plaintext value is shown exactly once, here, and never stored.
        $data = (new TokenResource($new->accessToken->loadMissing('tokenable')))->toArray($request)
            + ['plain_text_token' => $new->plainTextToken];

        return response()->json(['data' => $data], 201);
    }

    /**
     * The owner's settings for their token: whether a human developer sends the
     * sprint to review (the agent may not). Only the person in charge of the
     * agent changes it, not a product owner overseeing the project's tokens.
     */
    public function update(Request $request, Project $project, PersonalAccessToken $token): JsonResponse
    {
        $this->guardProjectVisible($request, $project);
        $this->guardTokenOnProject($project, $token);

        if (! $this->isOwner($request, $token)) {
            abort(403);
        }

        $data = $request->validate(['human_sends_to_review' => ['required', 'boolean']]);
        $token->forceFill($data)->save();

        return (new TokenResource($token->loadMissing('tokenable')))->response();
    }

    public function destroy(Request $request, Project $project, PersonalAccessToken $token): Response
    {
        $this->guardProjectVisible($request, $project);
        $this->guardTokenOnProject($project, $token);

        if (! $this->isOwner($request, $token) && ! $this->actor($request)->can('manageProjectTokens', $project)) {
            abort(403);
        }

        $token->delete();

        return response()->noContent();
    }

    /**
     * The token must belong to this project's scope, else it isn't part of this
     * list — 404 (don't leak tokens from other projects).
     */
    private function guardTokenOnProject(Project $project, PersonalAccessToken $token): void
    {
        if (! in_array("project:{$project->slug}", $token->abilities ?? [], true)) {
            abort(404);
        }
    }

    private function isOwner(Request $request, PersonalAccessToken $token): bool
    {
        return $token->tokenable_type === User::class && $token->tokenable_id === $this->actor($request)->id;
    }

    /**
     * Non-visible projects return 404 (don't leak existence), matching the other
     * project-scoped controllers.
     */
    private function guardProjectVisible(Request $request, Project $project): void
    {
        if (! $this->actor($request)->can('view', $project)) {
            abort(404);
        }
    }

    /**
     * The user tokens whose scope names this project. Abilities are stored as
     * JSON text, so a LIKE prefilter narrows the scan and an exact in-array check
     * removes any false positive (e.g. a slug that is a prefix of another).
     *
     * @return Collection<int, PersonalAccessToken>
     */
    private function tokensForProject(Project $project): Collection
    {
        $ability = "project:{$project->slug}";

        return PersonalAccessToken::query()
            ->where('tokenable_type', User::class)
            ->where('abilities', 'like', '%'.$ability.'%')
            ->with('tokenable')
            ->latest()
            ->get()
            ->filter(fn (PersonalAccessToken $token) => in_array($ability, $token->abilities ?? [], true))
            ->values();
    }
}
