<?php

namespace Tests\Feature\Api;

use App\Http\Middleware\EnsureTokenAbility;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TokenAbilityMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Test-only route exercising the middleware end-to-end.
        Route::middleware(['auth:sanctum', EnsureTokenAbility::class.':project:stories:read'])
            ->get('/api/projects/{project:slug}/test-stories', fn () => response()->json(['ok' => true]));
    }

    public function test_matching_ability_passes(): void
    {
        $project = Project::factory()->create(['slug' => 'devilsberg-os']);
        $agent = User::factory()->create(['is_agent' => true, 'password' => null]);
        $token = $agent->createToken('t', ['project:devilsberg-os:stories:read'])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/projects/{$project->slug}/test-stories")
            ->assertStatus(200);
    }

    public function test_wrong_slug_returns_403(): void
    {
        Project::factory()->create(['slug' => 'devilsberg-os']);
        $agent = User::factory()->create(['is_agent' => true, 'password' => null]);
        $token = $agent->createToken('t', ['project:kopplr-werkt:stories:read'])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/projects/devilsberg-os/test-stories')
            ->assertStatus(403);
    }

    public function test_wrong_action_returns_403(): void
    {
        Project::factory()->create(['slug' => 'devilsberg-os']);
        $agent = User::factory()->create(['is_agent' => true, 'password' => null]);
        $token = $agent->createToken('t', ['project:devilsberg-os:stories:write'])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/projects/devilsberg-os/test-stories')
            ->assertStatus(403);
    }

    public function test_wildcard_passes_anything(): void
    {
        $project = Project::factory()->create(['slug' => 'devilsberg-os']);
        $agent = User::factory()->create(['is_agent' => true, 'password' => null]);
        $token = $agent->createToken('t', ['*'])->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/projects/{$project->slug}/test-stories")
            ->assertStatus(200);
    }
}
