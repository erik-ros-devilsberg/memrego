<?php

namespace Tests\Feature\Auth;

use App\Models\Installation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MakeAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_an_admin_user_with_password_option(): void
    {
        $this->artisan('make:admin', [
            'email' => 'erik@devilsberg.com',
            '--password' => 'secret-pass-1',
            '--accept-licence' => true,
        ])->assertSuccessful();

        $user = User::where('email', 'erik@devilsberg.com')->first();

        $this->assertNotNull($user);
        $this->assertTrue($user->is_admin);
        $this->assertTrue(Hash::check('secret-pass-1', $user->password));
    }

    public function test_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->artisan('make:admin', [
            'email' => 'taken@example.com',
            '--password' => 'secret-pass-1',
            '--accept-licence' => true,
        ])->assertFailed();
    }

    public function test_rejects_short_password(): void
    {
        $this->artisan('make:admin', [
            'email' => 'erik@devilsberg.com',
            '--password' => 'short',
            '--accept-licence' => true,
        ])->assertFailed();
    }

    public function test_rejects_invalid_email(): void
    {
        $this->artisan('make:admin', [
            'email' => 'not-an-email',
            '--password' => 'secret-pass-1',
            '--accept-licence' => true,
        ])->assertFailed();
    }

    private const QUESTION = 'Type yes to accept the licence';

    public function test_it_shows_the_license_and_records_a_typed_yes(): void
    {
        $this->travelTo('2026-12-16 10:00');

        $this->artisan('make:admin', ['email' => 'Erik@devilsberg.com', '--password' => 'secret-pass-1'])
            ->expectsOutputToContain('https://memrego.eu/licence/')
            ->expectsOutputToContain('version 1.0')
            ->expectsQuestion(self::QUESTION, 'Yes')
            ->assertSuccessful();

        $installation = Installation::current();
        $this->assertSame('2026-12-16 10:00:00', $installation->license_accepted_at?->toDateTimeString());
        $this->assertSame('1.0', $installation->license_version);
        $this->assertSame('erik@devilsberg.com', $installation->license_accepted_by);
        $this->assertSame(1, User::count());
    }

    public function test_anything_but_yes_creates_no_admin(): void
    {
        foreach (['no', 'y', null] as $answer) {
            $this->artisan('make:admin', ['email' => 'erik@devilsberg.com', '--password' => 'secret-pass-1'])
                ->expectsQuestion(self::QUESTION, $answer)
                ->expectsOutputToContain('not accepted')
                ->assertFailed();
        }

        $this->assertSame(0, User::count());
        $this->assertSame(0, Installation::count());
    }

    public function test_the_flag_accepts_without_asking(): void
    {
        Installation::create(['palette' => ['oak-brown' => '#123456']]);

        $this->artisan('make:admin', ['email' => 'erik@devilsberg.com', '--password' => 'secret-pass-1', '--accept-licence' => true, '--no-interaction' => true])
            ->assertSuccessful();

        $this->assertSame(1, Installation::count());
        $this->assertSame('1.0', Installation::current()->license_version);
        $this->assertSame(['oak-brown' => '#123456'], Installation::current()->palette);
    }

    public function test_a_run_that_cannot_ask_names_the_flag(): void
    {
        $this->artisan('make:admin', ['email' => 'erik@devilsberg.com', '--password' => 'secret-pass-1', '--no-interaction' => true])
            ->expectsOutputToContain('--accept-licence')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_an_accepted_version_is_not_asked_again(): void
    {
        $accepted = ['license_accepted_at' => '2026-12-01 09:00:00', 'license_version' => '1.0', 'license_accepted_by' => 'first@example.com'];
        Installation::create($accepted);

        $this->artisan('make:admin', ['email' => 'erik@devilsberg.com', '--password' => 'secret-pass-1'])->assertSuccessful();

        $this->assertSame('first@example.com', Installation::current()->license_accepted_by);
        $this->assertSame('2026-12-01 09:00:00', Installation::current()->license_accepted_at?->toDateTimeString());
    }

    public function test_a_new_version_is_asked_again(): void
    {
        Installation::create(['license_accepted_at' => '2026-12-01 09:00:00', 'license_version' => '0.9', 'license_accepted_by' => 'first@example.com']);

        $this->artisan('make:admin', ['email' => 'erik@devilsberg.com', '--password' => 'secret-pass-1'])
            ->expectsQuestion(self::QUESTION, 'yes')
            ->assertSuccessful();

        $this->assertSame('1.0', Installation::current()->license_version);
        $this->assertSame('erik@devilsberg.com', Installation::current()->license_accepted_by);
    }

    public function test_a_failed_password_records_no_acceptance(): void
    {
        $this->artisan('make:admin', ['email' => 'erik@devilsberg.com', '--password' => 'short', '--accept-licence' => true])->assertFailed();

        $this->assertSame(0, Installation::count());
    }
}
