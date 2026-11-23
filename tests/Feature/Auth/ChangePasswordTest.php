<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * A signed-in user changes their password by giving the current one
 * (Fortify's `PUT /user/password`).
 */
class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    private function change(User $user, array $body)
    {
        return $this->actingAs($user)->putJson(route('user-password.update'), $body);
    }

    public function test_the_current_password_changes_it(): void
    {
        $user = User::factory()->create();

        $this->change($user, [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_a_wrong_current_password_is_refused(): void
    {
        $user = User::factory()->create();

        $this->change($user, [
            'current_password' => 'wrong',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_the_new_password_must_be_confirmed(): void
    {
        $this->change(User::factory()->create(), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'other-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->putJson(route('user-password.update'), [])->assertUnauthorized();
    }
}
