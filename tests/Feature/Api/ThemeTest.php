<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A person's theme (the original or Memrego 2027) is saved on their account,
 * so it follows them to every device. The original is the default, and the
 * theme is independent of the colour mode.
 */
class ThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_original_is_the_default_and_whoami_says_so(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route('api.whoami'))
            ->assertOk()
            ->assertJsonPath('theme', 'original');
    }

    public function test_a_person_switches_to_2027_and_back(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson(route('api.theme.update'), ['theme' => '2027'])
            ->assertOk()
            ->assertJsonPath('theme', '2027');
        $this->assertSame('2027', $user->fresh()?->theme);

        $this->actingAs($user)->putJson(route('api.theme.update'), ['theme' => 'original'])
            ->assertOk()
            ->assertJsonPath('theme', 'original');
    }

    public function test_the_theme_leaves_the_colour_mode_alone(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['colour_mode' => 'dark'])->save();

        $this->actingAs($user)->putJson(route('api.theme.update'), ['theme' => '2027'])
            ->assertOk()
            ->assertJsonPath('theme', '2027')
            ->assertJsonPath('colour_mode', 'dark');
    }

    public function test_only_original_or_2027_is_taken(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson(route('api.theme.update'), ['theme' => 'sepia'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme');
        $this->actingAs($user)->putJson(route('api.theme.update'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme');
        $this->assertSame('original', $user->fresh()?->theme);
    }

    public function test_unauthenticated_is_refused(): void
    {
        $this->putJson(route('api.theme.update'), ['theme' => '2027'])->assertUnauthorized();
    }

    public function test_an_agent_token_cannot_change_it(): void
    {
        $project = Project::factory()->create();
        $user = User::factory()->create();
        $project->users()->attach($user->id, ['role' => 'developer']);
        $plain = AgentToken::mint($user, 'agent', [$project])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$plain}")
            ->putJson(route('api.theme.update'), ['theme' => '2027'])
            ->assertForbidden();
        $this->assertSame('original', $user->fresh()?->theme);
    }
}
