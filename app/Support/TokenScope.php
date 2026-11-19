<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * An agent token's project scope: one `project:<id>` ability per project. The
 * id, not the slug, so a rename keeps the token working and a project that later
 * takes an old slug is not reached. There is no wildcard.
 */
final class TokenScope
{
    public static function ability(Project $project): string
    {
        return 'project:'.$project->id;
    }

    public static function covers(PersonalAccessToken $token, Project $project): bool
    {
        return in_array(self::ability($project), $token->abilities ?? [], true);
    }

    /**
     * The tokens scoped to this project. Abilities are stored as JSON text, so the
     * quoted ability matches exactly (`"project:4"` never matches `project:42`).
     *
     * @param  Builder<PersonalAccessToken>  $query
     * @return Builder<PersonalAccessToken>
     */
    public static function onProject(Builder $query, Project $project): Builder
    {
        return $query->where('abilities', 'like', '%"'.self::ability($project).'"%');
    }

    /**
     * The ids of the projects a token is scoped to.
     *
     * @return list<int>
     */
    public static function projectIds(PersonalAccessToken $token): array
    {
        $ids = [];
        foreach ($token->abilities ?? [] as $ability) {
            if (is_string($ability) && preg_match('/^project:(\d+)$/', $ability, $m) === 1) {
                $ids[] = (int) $m[1];
            }
        }

        return $ids;
    }
}
