<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The human API is rate-limited per user: one user past the limit gets 429s,
 * another user is not affected.
 */
class ApiRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_past_the_limit_gets_429_and_another_user_does_not(): void
    {
        config(['limits.api_per_minute' => 3]);
        $busy = User::factory()->create();
        $calm = User::factory()->create();

        $this->actingAs($busy);
        for ($i = 0; $i < 3; $i++) {
            $this->getJson(route('api.whoami'))->assertOk();
        }
        $this->getJson(route('api.whoami'))->assertTooManyRequests();

        $this->actingAs($calm);
        $this->getJson(route('api.whoami'))->assertOk();
    }

    public function test_the_public_logo_route_is_limited_per_ip(): void
    {
        config(['limits.api_per_minute' => 2]);

        $this->getJson(route('api.installation.logo.show'))->assertStatus(404);
        $this->getJson(route('api.installation.logo.show'))->assertStatus(404);
        $this->getJson(route('api.installation.logo.show'))->assertTooManyRequests();
    }
}
