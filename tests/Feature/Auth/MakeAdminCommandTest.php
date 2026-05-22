<?php

namespace Tests\Feature\Auth;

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
        ])->assertFailed();
    }

    public function test_rejects_short_password(): void
    {
        $this->artisan('make:admin', [
            'email' => 'erik@devilsberg.com',
            '--password' => 'short',
        ])->assertFailed();
    }

    public function test_rejects_invalid_email(): void
    {
        $this->artisan('make:admin', [
            'email' => 'not-an-email',
            '--password' => 'secret-pass-1',
        ])->assertFailed();
    }
}
