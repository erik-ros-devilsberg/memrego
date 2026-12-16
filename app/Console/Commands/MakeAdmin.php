<?php

namespace App\Console\Commands;

use App\Models\Installation;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\Console\Exception\MissingInputException;

class MakeAdmin extends Command
{
    protected $signature = 'make:admin {email} {--password=} {--name=} {--accept-licence : Accept the DBADB licence without being asked}';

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

        $version = (string) config('licence.version');
        $accepting = Installation::current()->license_version !== $version;
        if ($accepting && ! $this->acceptsLicense($version)) {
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

        DB::transaction(function () use ($name, $email, $password, $accepting, $version): void {
            User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'is_admin' => true,
            ]);
            if ($accepting) {
                Installation::current()->fill([
                    'license_accepted_at' => now(),
                    'license_version' => $version,
                    'license_accepted_by' => $email,
                ])->save();
            }
        });

        $this->info("Admin user created: {$email}");

        return self::SUCCESS;
    }

    /**
     * Every installation runs this command to get its first user, so this is
     * where its licence is accepted: by a typed yes, or by the flag.
     */
    private function acceptsLicense(string $version): bool
    {
        if ($this->option('accept-licence')) {
            return true;
        }

        $this->line("Memrego is licensed under the DBADB licence, version {$version}:");
        $this->line((string) config('licence.url'));

        try {
            $answer = $this->input->isInteractive() ? $this->ask('Type yes to accept the licence') : false;
        } catch (MissingInputException) {
            $answer = false;
        }
        if ($answer === false) {
            $this->error('Nobody can be asked to accept the licence here. Read it, then run this again with --accept-licence.');

            return false;
        }
        if (strtolower(trim((string) $answer)) !== 'yes') {
            $this->error('The licence was not accepted, so no admin was created.');

            return false;
        }

        return true;
    }
}
