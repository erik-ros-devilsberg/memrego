<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectTokenRequest;
use App\Http\Resources\TokenResource;
use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use App\Support\Audit;
use App\Support\TokenScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Create, list and revoke the Sanctum agent tokens scoped to one project, from
 * the dashboard instead of the `agent:token` CLI. A token carries a single
 * `project:<id>` scope and its reach is the owner's live role — so any member
 * may mint one they stay responsible for, while owners/admins oversee them all.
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
                'can_create' => $this->actor($request)->can('createToken', $project),
            ]])
            ->response();
    }

    public function store(StoreProjectTokenRequest $request, Project $project): JsonResponse
    {
        $this->authorize('createToken', $project);

        // The token is minted on the acting user, so its reach is exactly that
        // human's live role on this project — no elevation.
        $new = AgentToken::mint($this->actor($request), (string) $request->input('name'), [$project]);
        $new->accessToken->forceFill(['description' => $request->input('description')])->save();
        Audit::record($request, 'token.minted', $new->accessToken, [
            'name' => $new->accessToken->name,
            'owner_id' => $this->actor($request)->id,
        ], $project->id);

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
        $this->guardTokenOnProject($project, $token);

        $this->authorize('configureToken', [$project, $token]);

        $data = $request->validate(['human_sends_to_review' => ['required', 'boolean']]);
        $token->forceFill($data)->save();

        return (new TokenResource($token->loadMissing('tokenable')))->response();
    }

    public function destroy(Request $request, Project $project, PersonalAccessToken $token): Response
    {
        $this->guardTokenOnProject($project, $token);

        $this->authorize('revokeToken', [$project, $token]);

        $token->delete();
        Audit::record($request, 'token.revoked', $token, [
            'name' => $token->name,
            'owner_id' => $token->tokenable_id,
        ], $project->id);

        return response()->noContent();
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
