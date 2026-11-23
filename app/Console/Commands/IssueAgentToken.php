<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use App\Support\Audit;
use Illuminate\Console\Command;

class IssueAgentToken extends Command
{
    protected $signature = 'agent:token {email} {--name=cli} {--project=*} {--all}';

    protected $description = 'Issue a scoped Sanctum token for an agent acting as a human user. The token authenticates as that human and carries a project scope (a subset of the projects the human belongs to); what the agent may do is governed by the human\'s live role, not the token.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("No user found with email {$email}.");

            return self::FAILURE;
        }

        $slugs = $this->resolveSlugs($user);

        if ($slugs === null) {
            return self::FAILURE; // resolveSlugs already reported the reason
        }

        // Pure project scopes — no resource/action, no wildcard.
        $name = (string) $this->option('name');
        $projects = Project::whereIn('slug', $slugs)->orderBy('slug')->get();
        $token = AgentToken::mint($user, $name, $projects);
        Audit::record(null, 'token.minted', $token->accessToken, [
            'name' => $name,
            'owner_id' => $user->id,
            'projects' => $projects->pluck('id')->all(),
        ]);

        $this->info("Token for {$email} ({$name}) scoped to: ".implode(', ', $slugs));
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }

    /**
     * The project slugs the token will be scoped to, or null if the request is
     * invalid (an error has already been printed and no token should be minted).
     *
     * @return list<string>|null
     */
    private function resolveSlugs(User $user): ?array
    {
        // --all is a convenience for "every project I currently belong to"
        // (every project, for an admin who reaches them all).
        if ($this->option('all')) {
            $slugs = $user->is_admin
                ? Project::orderBy('slug')->pluck('slug')->all()
                : $user->projects()->orderBy('slug')->pluck('slug')->all();
        } else {
            $slugs = array_values(array_unique(array_map(
                fn ($slug) => strtolower(trim((string) $slug)),
                (array) $this->option('project'),
            )));
        }

        if (empty($slugs)) {
            $this->error('Specify at least one project with --project=<slug> (repeatable), or --all.');

            return null;
        }

        foreach ($slugs as $slug) {
            if ($slug === '*' || $slug === '') {
                $this->error('Wildcard scopes are not allowed — name each project explicitly.');

                return null;
            }

            $project = Project::where('slug', $slug)->first();

            if (! $project) {
                $this->error("No project found with slug {$slug}.");

                return null;
            }

            // A token can never reach further than its owner: a non-admin may
            // only scope to projects they hold a role on. Admins reach all.
            if (! $user->is_admin && ! $user->belongsToProject($project)) {
                $this->error("{$user->email} has no role on project {$slug}; cannot scope a token to it.");

                return null;
            }
        }

        return array_values($slugs);
    }
}
