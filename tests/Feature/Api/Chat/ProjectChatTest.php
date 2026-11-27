<?php

namespace Tests\Feature\Api\Chat;

use App\Models\ChatMessage;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The project's one chat, as people read it: every member reads and posts,
 * each message names its sender, and each person has their own unread count.
 */
class ProjectChatTest extends TestCase
{
    use ChatHelpers;
    use RefreshDatabase;

    public function test_unauthenticated_is_refused(): void
    {
        $project = Project::factory()->create();

        $this->getJson(route('api.projects.chat.index', $project))->assertUnauthorized();
        $this->postJson(route('api.projects.chat.store', $project), ['body' => 'Hi'])->assertUnauthorized();
    }

    public function test_a_non_member_gets_404(): void
    {
        $project = Project::factory()->create();
        $this->said($project, $this->member('developer', $project), 'Hidden');
        $outsider = User::factory()->create(['is_admin' => false]);

        $this->actingAs($outsider)->getJson(route('api.projects.chat.index', $project))->assertNotFound();
        $this->actingAs($outsider)->postJson(route('api.projects.chat.store', $project), ['body' => 'Hi'])->assertNotFound();
    }

    public function test_every_member_reads_the_whole_chat_oldest_first_with_each_sender(): void
    {
        $project = Project::factory()->create();
        $dev = $this->member('developer', $project, 'Ada');
        $token = $this->token($dev, $project, 'builder');
        $this->said($project, $dev, 'Start with story 3');
        $this->said($project, $token, 'Work package 1 done');

        foreach (['stakeholder', 'product-owner', 'developer'] as $role) {
            $this->actingAs($this->member($role, $project))
                ->getJson(route('api.projects.chat.index', $project))
                ->assertOk()
                ->assertJsonPath('data.*.body', ['Start with story 3', 'Work package 1 done'])
                ->assertJsonPath('data.0.sender', 'human')
                ->assertJsonPath('data.0.author', ['id' => $dev->id, 'name' => 'Ada'])
                ->assertJsonPath('data.0.agent', null)
                ->assertJsonPath('data.1.sender', 'agent')
                ->assertJsonPath('data.1.agent', 'builder')
                ->assertJsonPath('data.1.author', ['id' => $dev->id, 'name' => 'Ada']);
        }
    }

    public function test_a_member_posts_under_their_own_name(): void
    {
        $project = Project::factory()->create();
        $po = $this->member('product-owner', $project, 'Erik');

        $this->actingAs($po)->postJson(route('api.projects.chat.store', $project), ['body' => 'Story 3 first'])
            ->assertCreated()
            ->assertJsonPath('data.sender', 'human')
            ->assertJsonPath('data.author', ['id' => $po->id, 'name' => 'Erik'])
            ->assertJsonPath('data.body', 'Story 3 first');

        $message = ChatMessage::sole();
        $this->assertSame($po->id, $message->user_id);
        $this->assertNull($message->token_id);
    }

    public function test_a_body_is_required_and_at_most_4000_characters(): void
    {
        $project = Project::factory()->create();
        $dev = $this->member('developer', $project);

        $this->actingAs($dev)->postJson(route('api.projects.chat.store', $project), ['body' => '  '])
            ->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->actingAs($dev)->postJson(route('api.projects.chat.store', $project), ['body' => str_repeat('a', 4001)])
            ->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->assertSame(0, ChatMessage::count());
    }

    public function test_each_person_counts_what_is_new_to_them_and_reading_clears_only_theirs(): void
    {
        $project = Project::factory()->create();
        $dev = $this->member('developer', $project);
        $po = $this->member('product-owner', $project);
        $token = $this->token($dev, $project);
        $this->said($project, $dev, 'Mine');
        $this->said($project, $token, 'My agent');
        $this->said($project, $po, 'From the PO');

        // Their own messages are never new to them; their agent's are.
        $this->actingAs($dev)->getJson(route('api.projects.chat.unread', $project))->assertOk()->assertJsonPath('data.unread', 2);
        $this->actingAs($po)->getJson(route('api.projects.chat.unread', $project))->assertOk()->assertJsonPath('data.unread', 2);

        $this->actingAs($dev)->getJson(route('api.projects.chat.index', $project))->assertOk();

        $this->actingAs($dev)->getJson(route('api.projects.chat.unread', $project))->assertJsonPath('data.unread', 0);
        $this->actingAs($po)->getJson(route('api.projects.chat.unread', $project))->assertJsonPath('data.unread', 2);

        $this->said($project, $po, 'One more');
        $this->actingAs($dev)->getJson(route('api.projects.chat.unread', $project))->assertJsonPath('data.unread', 1);
    }

    public function test_another_projects_chat_never_shows(): void
    {
        $project = Project::factory()->create();
        $other = Project::factory()->create();
        $dev = $this->member('developer', $project);
        $other->users()->attach($dev->id, ['role' => 'developer']);
        $this->said($other, $dev, 'Elsewhere');

        $this->actingAs($dev)->getJson(route('api.projects.chat.index', $project))->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($dev)->getJson(route('api.projects.chat.unread', $project))->assertJsonPath('data.unread', 0);
    }

    public function test_an_archived_project_takes_no_new_message(): void
    {
        $project = Project::factory()->create(['status' => 'archived']);
        $dev = $this->member('developer', $project);

        $this->actingAs($dev)->getJson(route('api.projects.chat.index', $project))->assertOk();
        $this->actingAs($dev)->postJson(route('api.projects.chat.store', $project), ['body' => 'Hi'])->assertForbidden();
    }
}
