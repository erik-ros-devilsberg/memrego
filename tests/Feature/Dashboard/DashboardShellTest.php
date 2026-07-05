<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardShellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Vite manifest isn't built in tests — render placeholders instead.
        $this->withoutVite();
    }

    public function test_unauthenticated_request_to_dashboard_redirects_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/dashboard/projects')->assertRedirect('/login');
    }

    public function test_user_without_two_factor_confirmed_can_reach_dashboard(): void
    {
        // POC unblock (story 20): mandatory 2FA enrollment is removed, so a user
        // who has not enrolled reaches the dashboard instead of the setup redirect.
        $user = User::factory()->create(['two_factor_confirmed_at' => null]);
        $this->actingAs($user)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('id="app"', false);
    }

    public function test_authenticated_user_sees_the_spa_shell_at_root(): void
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => now()]);

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertStatus(200);
        $response->assertSee('id="app"', false);
        $response->assertSee('__DASHBOARD_BOOT__', false);
        $response->assertSee($user->name);
    }

    public function test_subroute_serves_the_same_spa_shell(): void
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => now()]);

        $this->actingAs($user)
            ->get('/dashboard/projects')
            ->assertStatus(200)
            ->assertSee('id="app"', false);
    }

    public function test_deeply_nested_subroute_also_serves_the_shell(): void
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => now()]);

        $this->actingAs($user)
            ->get('/dashboard/projects/devilsberg-os/stories/new')
            ->assertStatus(200)
            ->assertSee('id="app"', false);
    }
}
