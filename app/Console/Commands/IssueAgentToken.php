<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class IssueAgentToken extends Command
{
    protected $signature = 'agent:token {email} {--name=cli} {--ability=*}';

    protected $description = 'Issue a Sanctum personal access token for an agent user.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("No user found with email {$email}.");

            return self::FAILURE;
        }

        if (! $user->is_agent) {
            $this->error("{$email} is not an agent. Tokens are only issued to agent users.");

            return self::FAILURE;
        }

        /** @var string[] $abilities */
        $abilities = (array) $this->option('ability');
        if (empty($abilities)) {
            $abilities = ['*'];
        }

        $name = (string) $this->option('name');

        $token = $user->createToken($name, $abilities);

        $this->info("Token for {$email} ({$name}):");
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
