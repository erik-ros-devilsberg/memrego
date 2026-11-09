<?php

namespace Tests\Feature\Api\Chat;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The viewer's chats in a project: one per agent token of theirs scoped to it,
 * with how many of the agent's messages they have not read. Never anyone else's,
 * a product owner's or an admin's view included.
 */
class IndexTest extends TestCase
{
    use ChatHelpers;
    use RefreshDatabase;

    public function test_a_member_lists_their_own_chats_with_unread_counts(): void
    {
        $project = Project::factory()->create();
        $dev = $this->member('developer', $project);
        $first = $this->token($dev, [$project->slug], 'builder');
        $second = $this->token($dev, [$project->slug], 'reviewer');
        $this->message($project, $first, 'agent', 'Read', '2026-11-01 10:00:00');
        $this->message($project, $first, 'agent', 'New');
        $this->message($project, $first, 'human', 'Mine, never counted');
        $this->message($project, $second, 'agent', 'New too');
        $this->message($project, $second, 'agent', 'And another');

        $this->actingAs($dev)->getJson(route('api.projects.chats.index', $project))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.token_id', $first->id)
            ->assertJsonPath('data.0.name', 'builder')
            ->assertJsonPath('data.0.unread', 1)
            ->assertJsonPath('data.1.name', 'reviewer')
            ->assertJsonPath('data.1.unread', 2);
    }

    public function test_tokens_of_other_people_or_projects_are_not_listed(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $owner = $this->member('product-owner', $project);
        $dev = $this->member('developer', $project);
        $this->token($dev, [$project->slug]);
        $other->users()->attach($owner->id, ['role' => 'product-owner']);
        $this->token($owner, [$other->slug]);

        $this->actingAs($owner)->getJson(route('api.projects.chats.index', $project))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_an_admin_sees_only_their_own_chats(): void
    {
        $project = Project::factory()->create();
        $this->token($this->member('developer', $project), [$project->slug]);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->getJson(route('api.projects.chats.index', $project))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_a_non_member_gets_404_and_a_guest_401(): void
    {
        $project = Project::factory()->create();

        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->getJson(route('api.projects.chats.index', $project))
            ->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->getJson(route('api.projects.chats.index', $project))->assertUnauthorized();
    }
}
