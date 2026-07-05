<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_renders(): void
    {
        $this->get('/login')
            ->assertStatus(200)
            ->assertSee('Sign in');
    }

    public function test_unauthenticated_request_to_dashboard_redirects_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_wrong_password_redirects_back_with_errors(): void
    {
        User::factory()->create([
            'email' => 'erik@devilsberg.com',
            'password' => Hash::make('correct-password'),
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => 'erik@devilsberg.com',
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_no_registration_route(): void
    {
        $this->get('/register')->assertStatus(404);
    }

    public function test_root_sends_unconfirmed_user_to_dashboard(): void
    {
        // POC unblock (story 20): the root route no longer diverts an
        // authenticated-but-unenrolled user to the 2FA setup flow.
        $user = User::factory()->create(['two_factor_confirmed_at' => null]);

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('dashboard'));
    }

    public function test_logout_invalidates_session(): void
    {
        $user = User::factory()->create([
            'two_factor_confirmed_at' => now(),
        ]);

        $this->actingAs($user);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }
}
