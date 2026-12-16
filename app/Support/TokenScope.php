<?php

namespace App\Support;

use App\Models\AgentTokenProject;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * An agent token's projects: one `agent_token_projects` row per project it
 * reaches, with the settings the token has on that project. By project id, not
 * slug, so a rename keeps the token working and a project that later takes an
 * old slug is not reached. There is no wildcard. This is the only place that
 * reads or writes the table.
 */
final class TokenScope
{
    /**
     * Let the token reach a project; false when it already did, and then it keeps
     * its settings there.
     */
    public static function add(PersonalAccessToken $token, Project $project): bool
    {
        return AgentTokenProject::firstOrCreate(['token_id' => $token->id, 'project_id' => $project->id])->wasRecentlyCreated;
    }

    public static function remove(PersonalAccessToken $token, Project $project): void
    {
        self::row($token, $project)?->delete();
    }

    public static function covers(PersonalAccessToken $token, Project $project): bool
    {
        return self::row($token, $project) !== null;
    }

    /**
     * The tokens that reach this project, each with its `human_sends_to_review`
     * on the project.
     *
     * @param  Builder<PersonalAccessToken>  $query
     * @return Builder<PersonalAccessToken>
     */
    public static function onProject(Builder $query, Project $project): Builder
    {
        return $query
            ->join('agent_token_projects', 'agent_token_projects.token_id', '=', 'personal_access_tokens.id')
            ->where('agent_token_projects.project_id', $project->id)
            ->select('personal_access_tokens.*', 'agent_token_projects.human_sends_to_review');
    }

    /**
     * The projects of each of these tokens by token id, in name order, with the
     * token's settings on each.
     *
     * @param  list<int>  $tokenIds
     * @return array<int, list<array{slug: string, name: string, human_sends_to_review: bool}>>
     */
    public static function projectsByToken(array $tokenIds): array
    {
        $projects = array_fill_keys($tokenIds, []);
        $rows = AgentTokenProject::whereIn('token_id', $tokenIds)->with('project')->get()
            ->sortBy(fn (AgentTokenProject $row) => mb_strtolower($row->project->name));

        foreach ($rows as $row) {
            $projects[$row->token_id][] = [
                'slug' => $row->project->slug,
                'name' => $row->project->name,
                'human_sends_to_review' => $row->human_sends_to_review,
            ];
        }

        return $projects;
    }

    /**
     * The ids of the projects a token reaches.
     *
     * @return list<int>
     */
    public static function projectIds(PersonalAccessToken $token): array
    {
        return self::ids(AgentTokenProject::where('token_id', $token->id));
    }

    /**
     * The ids of the projects where a human developer, not this agent, sends the
     * sprint to review.
     *
     * @return list<int>
     */
    public static function humanReviewedProjectIds(PersonalAccessToken $token): array
    {
        return self::ids(AgentTokenProject::where('token_id', $token->id)->where('human_sends_to_review', true));
    }

    /**
     * Whether a human developer sends this project's sprints to review. On for a
     * project the token does not reach.
     */
    public static function humanSendsToReview(PersonalAccessToken $token, Project $project): bool
    {
        return self::row($token, $project)->human_sends_to_review ?? true;
    }

    public static function setHumanSendsToReview(PersonalAccessToken $token, Project $project, bool $on): void
    {
        self::row($token, $project)?->update(['human_sends_to_review' => $on]);
    }

    private static function row(PersonalAccessToken $token, Project $project): ?AgentTokenProject
    {
        return AgentTokenProject::where('token_id', $token->id)->where('project_id', $project->id)->first();
    }

    /**
     * @param  Builder<AgentTokenProject>  $rows
     * @return list<int>
     */
    private static function ids(Builder $rows): array
    {
        return array_values($rows->orderBy('project_id')->get()->map(fn (AgentTokenProject $row) => $row->project_id)->all());
    }
}
