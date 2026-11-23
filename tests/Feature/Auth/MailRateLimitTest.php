<?php

namespace Tests\Feature\Auth;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Mail-sending endpoints are rate-limited per sender (user, or IP while signed
 * out) and per target address, so nobody can flood an inbox through the hub.
 */
class MailRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function owner(Project $project): User
    {
        $user = User::factory()->create(['two_factor_confirmed_at' => now()]);
        $project->users()->attach($user->id, ['role' => 'product-owner']);

        return $user;
    }

    private function invite(User $owner, Project $project, string $email): TestResponse
    {
        return $this->actingAs($owner)->postJson(
            route('api.projects.members.store', $project),
            ['email' => $email, 'role' => 'developer'],
        );
    }

    public function test_reset_links_are_limited_per_target_address(): void
    {
        config(['limits.mail_per_address_per_hour' => 2, 'limits.mail_per_sender_per_hour' => 50]);
        User::factory()->create(['email' => 'target@example.com']);

        $this->postJson(route('password.email'), ['email' => 'target@example.com'])->assertOk();
        $this->postJson(route('password.email'), ['email' => 'target@example.com'])->assertOk();
        $this->postJson(route('password.email'), ['email' => 'TARGET@example.com'])->assertTooManyRequests();
        $this->postJson(route('password.email'), ['email' => 'other@example.com'])->assertOk();
    }

    public function test_reset_links_are_limited_per_ip(): void
    {
        config(['limits.mail_per_address_per_hour' => 50, 'limits.mail_per_sender_per_hour' => 2]);

        $this->postJson(route('password.email'), ['email' => 'a@example.com'])->assertOk();
        $this->postJson(route('password.email'), ['email' => 'b@example.com'])->assertOk();
        $this->postJson(route('password.email'), ['email' => 'c@example.com'])->assertTooManyRequests();
    }

    public function test_invites_are_limited_per_user(): void
    {
        config(['limits.mail_per_address_per_hour' => 50, 'limits.mail_per_sender_per_hour' => 2]);
        $project = Project::factory()->create();
        $owner = $this->owner($project);

        $this->invite($owner, $project, 'a@example.com')->assertCreated();
        $this->invite($owner, $project, 'b@example.com')->assertCreated();
        $this->invite($owner, $project, 'c@example.com')->assertTooManyRequests();

        $other = $this->owner($project);
        $this->invite($other, $project, 'd@example.com')->assertCreated();
    }

    public function test_invites_are_limited_per_target_address(): void
    {
        config(['limits.mail_per_address_per_hour' => 1, 'limits.mail_per_sender_per_hour' => 50]);
        $first = Project::factory()->create();
        $second = Project::factory()->create();

        $this->invite($this->owner($first), $first, 'target@example.com')->assertCreated();
        $this->invite($this->owner($second), $second, 'Target@example.com')->assertTooManyRequests();
    }
}
