<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakeAgent extends Command
{
    protected $signature = 'make:agent {email} {--name=}';

    protected $description = 'Create an agent user. Agents have no password — their personal access token is the credential.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error("Not a valid email: {$email}");

            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error("A user with email {$email} already exists.");

            return self::FAILURE;
        }

        $name = (string) ($this->option('name') ?? strstr($email, '@', true));

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => null,
            'is_agent' => true,
        ]);

        $this->info("Agent user created: {$email}");

        return self::SUCCESS;
    }
}
