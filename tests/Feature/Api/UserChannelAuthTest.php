<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Live updates: the SPA listens on its user's own private channel; the server
// picks per event which users may hear it. Only that user may join it, only
// with a session (an agent's token gets no push).
class UserChannelAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The test env broadcasts to `null`, which signs nothing; authorising a
        // private channel needs a real broadcaster to answer. The channels were
        // registered on `null` at boot, so they are registered again on it.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        require base_path('routes/channels.php');
    }

    private function join(User $owner)
    {
        return $this->postJson('/api/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-user.'.$owner->id,
        ]);
    }

    public function test_a_user_may_join_their_own_channel(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->actingAs($user);

        $this->join($user)->assertOk()->assertJsonStructure(['auth']);
    }

    public function test_a_user_may_not_join_another_users_channel(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]));

        $this->join(User::factory()->create())->assertForbidden();
    }

    public function test_an_admin_may_not_join_another_users_channel(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->join(User::factory()->create())->assertForbidden();
    }

    public function test_a_guest_may_not_join(): void
    {
        $this->join(User::factory()->create())->assertUnauthorized();
    }

    public function test_an_agent_token_may_not_join(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        Sanctum::actingAs($user, ['*']);

        $this->join($user)->assertForbidden();
    }
}
