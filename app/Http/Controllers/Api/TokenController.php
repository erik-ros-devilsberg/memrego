<?php

namespace App\Http\Controllers\Api;

use App\Actions\Tokens\RenameAgentToken;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTokenRequest;
use App\Http\Requests\UpdateTokenRequest;
use App\Http\Resources\NewTokenResource;
use App\Http\Resources\TokenResource;
use App\Support\AgentToken;
use App\Support\Audit;
use App\Support\TokenScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The signed-in person's own agent tokens, on any project or none: list, create,
 * rename and revoke. A token on one project is ProjectTokenController's.
 */
class TokenController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tokens = $this->actor($request)->tokens()->with('tokenable')->latest()->get();
        $projects = TokenScope::projectsByToken(array_values($tokens->map(fn (PersonalAccessToken $token) => (int) $token->id)->all()));
        $tokens->each(fn (PersonalAccessToken $token) => $token->setAttribute('projects', $projects[$token->id]));

        return TokenResource::collection($tokens)->response();
    }

    /**
     * A new token for the chosen projects. Its reach is its owner's live role on
     * each.
     */
    public function store(StoreTokenRequest $request): JsonResponse
    {
        $projects = $request->projects();
        $new = AgentToken::mint($this->actor($request), $request->string('name')->value(), $projects);
        $token = $new->accessToken;
        $token->forceFill(['description' => $request->input('description')])->save();
        Audit::record($request, 'token.minted', $token, [
            'name' => $token->name,
            'owner_id' => $token->tokenable_id,
            'projects' => $projects->pluck('id')->all(),
        ]);

        $token->setAttribute('projects', TokenScope::projectsByToken([$token->id])[$token->id]);

        // The plaintext value is shown exactly once, here, and never stored.
        return (new NewTokenResource($new))->response()->setStatusCode(201);
    }

    /**
     * Renaming a token renames the agent, its earlier messages and comments too.
     */
    public function update(UpdateTokenRequest $request, PersonalAccessToken $token, RenameAgentToken $rename): JsonResponse
    {
        $this->authorize('rename', $token);

        $name = $request->string('name')->value();
        if ($name !== $token->name) {
            DB::transaction(function () use ($request, $token, $rename, $name) {
                $from = $token->name;
                $rename->handle($token, $name);
                Audit::record($request, 'token.renamed', $token, [
                    'from' => $from,
                    'to' => $token->name,
                    'owner_id' => $token->tokenable_id,
                ]);
            });
        }

        $token->setAttribute('projects', TokenScope::projectsByToken([$token->id])[$token->id]);

        return (new TokenResource($token->loadMissing('tokenable')))->response();
    }

    public function destroy(Request $request, PersonalAccessToken $token): Response
    {
        $this->authorize('revoke', $token);

        $token->delete();
        Audit::record($request, 'token.revoked', $token, [
            'name' => $token->name,
            'owner_id' => $token->tokenable_id,
        ]);

        return response()->noContent();
    }
}
