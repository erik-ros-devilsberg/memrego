<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A person's colour mode (light or dark) is saved on their account, so it
 * follows them to every device. Light is the default.
 */
class ColourModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_light_is_the_default_and_whoami_says_so(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route('api.whoami'))
            ->assertOk()
            ->assertJsonPath('colour_mode', 'light');
    }

    public function test_a_person_switches_to_dark_and_back(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson(route('api.colour-mode.update'), ['colour_mode' => 'dark'])
            ->assertOk()
            ->assertJsonPath('colour_mode', 'dark');
        $this->assertSame('dark', $user->fresh()?->colour_mode);

        $this->actingAs($user)->putJson(route('api.colour-mode.update'), ['colour_mode' => 'light'])
            ->assertOk()
            ->assertJsonPath('colour_mode', 'light');
    }

    public function test_only_light_or_dark_is_taken(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson(route('api.colour-mode.update'), ['colour_mode' => 'sepia'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('colour_mode');
        $this->actingAs($user)->putJson(route('api.colour-mode.update'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('colour_mode');
        $this->assertSame('light', $user->fresh()?->colour_mode);
    }

    public function test_unauthenticated_is_refused(): void
    {
        $this->putJson(route('api.colour-mode.update'), ['colour_mode' => 'dark'])->assertUnauthorized();
    }

    public function test_an_agent_token_cannot_change_it(): void
    {
        $project = Project::factory()->create();
        $user = User::factory()->create();
        $project->users()->attach($user->id, ['role' => 'developer']);
        $plain = AgentToken::mint($user, 'agent', [$project])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$plain}")
            ->putJson(route('api.colour-mode.update'), ['colour_mode' => 'dark'])
            ->assertStatus(403);
        $this->assertSame('light', $user->fresh()?->colour_mode);
    }
}
