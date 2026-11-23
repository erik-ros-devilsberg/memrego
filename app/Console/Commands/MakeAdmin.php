<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class MakeAdmin extends Command
{
    protected $signature = 'make:admin {email} {--password=} {--name=}';

    protected $description = 'Create an admin user. Public registration is disabled — this is the only way to add users.';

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

        $password = (string) ($this->option('password') ?? '');
        if ($password === '') {
            $password = (string) $this->secret('Password');
            $confirm = (string) $this->secret('Confirm password');
            if ($password !== $confirm) {
                $this->error('Passwords do not match.');

                return self::FAILURE;
            }
        }

        $check = Validator::make(['password' => $password], ['password' => ['required', 'string', Password::default()]]);
        if ($check->fails()) {
            $this->error((string) $check->errors()->first('password'));

            return self::FAILURE;
        }

        $name = (string) ($this->option('name') ?? strstr($email, '@', true));

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'is_admin' => true,
        ]);

        $this->info("Admin user created: {$email}");

        return self::SUCCESS;
    }
}
