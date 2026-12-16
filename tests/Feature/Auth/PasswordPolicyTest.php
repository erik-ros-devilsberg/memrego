<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

/**
 * One password policy, `Password::defaults()`: a minimum of 8 and nothing
 * else (no external checks). Every place that sets a password uses it, so
 * changing the policy changes them all.
 */
class PasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_policy_is_a_minimum_of_8_and_nothing_else(): void
    {
        $this->assertNotNull(Password::$defaultCallback, 'Password::defaults() is set explicitly');

        $rules = Password::default()->appliedRules();
        $this->assertSame(8, $rules['min']);
        $this->assertFalse($rules['uncompromised']);
        $this->assertFalse($rules['mixedCase'] || $rules['letters'] || $rules['numbers'] || $rules['symbols']);
    }

    public function test_changing_a_password_follows_the_policy(): void
    {
        Password::defaults(fn () => Password::min(12));

        $this->actingAs(User::factory()->create())->putJson(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'ten-chars!',
            'password_confirmation' => 'ten-chars!',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_a_reset_follows_the_policy(): void
    {
        Password::defaults(fn () => Password::min(12));
        $user = User::factory()->create(['email' => 'erik@devilsberg.com']);

        $this->postJson(route('password.update'), [
            'token' => PasswordBroker::broker()->createToken($user),
            'email' => 'erik@devilsberg.com',
            'password' => 'ten-chars!',
            'password_confirmation' => 'ten-chars!',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_make_admin_follows_the_policy(): void
    {
        Password::defaults(fn () => Password::min(12));

        $this->artisan('make:admin', ['email' => 'erik@devilsberg.com', '--password' => 'ten-chars!', '--accept-licence' => true])->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'erik@devilsberg.com']);
    }
}
