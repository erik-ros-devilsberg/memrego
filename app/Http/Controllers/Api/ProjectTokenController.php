<?php

namespace App\Http\Controllers\Api;

use App\Actions\Tokens\RenameAgentToken;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProjectTokenRequest;
use App\Http\Requests\UpdateProjectTokenRequest;
use App\Http\Resources\NewTokenResource;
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
use Illuminate\Support\Facades\DB;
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
        return (new NewTokenResource($new))->response()->setStatusCode(201);
    }

    /**
     * A token's name and its owner's settings. Renaming (the agent's name) is
     * for whoever may revoke it, and renames the agent's earlier chat messages
     * and comments. Whether a human developer sends the sprint to review is the
     * owner's alone, not a product owner's overseeing the project's tokens.
     */
    public function update(UpdateProjectTokenRequest $request, Project $project, PersonalAccessToken $token, RenameAgentToken $rename): JsonResponse
    {
        $this->guardTokenOnProject($project, $token);

        if ($request->has('name')) {
            $this->authorize('renameToken', [$project, $token]);
        }
        if ($request->has('human_sends_to_review')) {
            $this->authorize('configureToken', [$project, $token]);
        }

        DB::transaction(function () use ($request, $project, $token, $rename) {
            if ($request->has('human_sends_to_review')) {
                $token->forceFill(['human_sends_to_review' => $request->boolean('human_sends_to_review')])->save();
            }
            if ($request->has('name') && $request->string('name')->value() !== $token->name) {
                $from = $token->name;
                $rename->handle($token, $request->string('name')->value());
                Audit::record($request, 'token.renamed', $token, [
                    'from' => $from,
                    'to' => $token->name,
                    'owner_id' => $token->tokenable_id,
                ], $project->id);
            }
        });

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
