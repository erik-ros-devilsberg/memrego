<?php

namespace Tests\Feature\Api;

use App\Models\Project;
use App\Models\Submission;
use App\Models\User;
use App\Support\AgentToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Image uploads are rate-limited per user, one budget across the human and
 * the agent API, and the installation logo counts against it too.
 */
class UploadRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Submission $request;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        config(['limits.uploads_per_hour' => 2]);

        $this->project = Project::factory()->create();
        $this->user = User::factory()->create(['is_admin' => true, 'two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($this->user->id, ['role' => 'product-owner']);
        $this->request = Submission::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->user->id]);
    }

    private function image(): UploadedFile
    {
        return UploadedFile::fake()->image('shot.png', 40, 30);
    }

    private function uploadAsHuman(User $user)
    {
        return $this->actingAs($user)->post(
            route('api.projects.submissions.images.store', [$this->project, $this->request]),
            ['image' => $this->image()],
            ['Accept' => 'application/json'],
        );
    }

    public function test_a_user_past_the_limit_gets_429_and_another_user_does_not(): void
    {
        $this->uploadAsHuman($this->user)->assertCreated();
        $this->uploadAsHuman($this->user)->assertCreated();
        $this->uploadAsHuman($this->user)->assertTooManyRequests();

        $other = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $this->project->users()->attach($other->id, ['role' => 'product-owner']);
        $this->uploadAsHuman($other)->assertCreated();
    }

    public function test_the_agent_api_and_the_logo_share_the_users_budget(): void
    {
        $this->uploadAsHuman($this->user)->assertCreated();

        $this->actingAs($this->user)->post(
            route('api.installation.logo.store'),
            ['logo' => $this->image()],
            ['Accept' => 'application/json'],
        )->assertSuccessful();

        $token = AgentToken::mint($this->user, 'agent', [$this->project])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->post(
            route('api.agent.projects.submissions.images.store', [$this->project, $this->request]),
            ['image' => $this->image()],
            ['Accept' => 'application/json'],
        )->assertTooManyRequests();
    }
}
