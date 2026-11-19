<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Laravel\Sanctum\NewAccessToken;

/**
 * The one way an agent token is minted: scoped to the given projects by id
 * (TokenScope) and expiring a year from now. The `memrego_` prefix on the
 * plaintext comes from `sanctum.token_prefix`.
 */
final class AgentToken
{
    /**
     * @param  iterable<Project>  $projects
     */
    public static function mint(User $owner, string $name, iterable $projects): NewAccessToken
    {
        $abilities = [];
        foreach ($projects as $project) {
            $abilities[] = TokenScope::ability($project);
        }

        return $owner->createToken($name, $abilities, now()->addYear());
    }
}
