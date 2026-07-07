<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class IssueAgentToken extends Command
{
    protected $signature = 'agent:token {email} {--name=cli} {--ability=*}';

    protected $description = 'Issue a scoped Sanctum token to a human user for use by an agent (drop it in the agent repo config).';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("No user found with email {$email}.");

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
