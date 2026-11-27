<?php

namespace Tests\Feature\Migrations;

use App\Models\ChatMessage;
use App\Models\ChatRead;
use App\Models\Project;
use App\Models\User;
use App\Support\TokenScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * One chat per project: each message names its person (and the agent, by the
 * token's name, when an agent wrote it), read state is a mark per reader, and
 * revoking a token keeps its messages. Existing chats carry over, already read.
 * We drive down() and up() around rows seeded in the old shape.
 */
class ShareChatPerProjectTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_11_27_100000_share_chat_per_project.php');
    }

    public function test_existing_chats_carry_over_with_their_people_and_already_read(): void
    {
        $migration = $this->migration();
        $migration->down();

        $project = Project::factory()->create();
        $owner = User::factory()->create(['name' => 'Ada']);
        $member = User::factory()->create();
        $project->users()->attach($owner->id, ['role' => 'developer']);
        $project->users()->attach($member->id, ['role' => 'stakeholder']);
        $token = $owner->createToken('builder', [TokenScope::ability($project)])->accessToken;
        $agentId = DB::table('chat_messages')->insertGetId(['project_id' => $project->id, 'token_id' => $token->id, 'sender' => 'agent', 'body' => 'Done', 'created_at' => now(), 'updated_at' => now()]);
        $humanId = DB::table('chat_messages')->insertGetId(['project_id' => $project->id, 'token_id' => $token->id, 'sender' => 'human', 'body' => 'Thanks', 'created_at' => now(), 'updated_at' => now()]);

        $migration->up();

        $agent = ChatMessage::findOrFail($agentId);
        $this->assertSame($owner->id, $agent->user_id);
        $this->assertSame('builder', $agent->agent_name);
        $this->assertSame($token->id, $agent->token_id);
        $human = ChatMessage::findOrFail($humanId);
        $this->assertSame($owner->id, $human->user_id);
        $this->assertNull($human->agent_name);
        $this->assertNull($human->token_id);

        // Every member and the token start with everything read: no flood of pills.
        foreach ([$owner->id, $member->id] as $userId) {
            $this->assertSame($humanId, ChatRead::where('project_id', $project->id)->where('user_id', $userId)->value('last_read_id'));
        }
        $this->assertSame($humanId, ChatRead::where('project_id', $project->id)->where('token_id', $token->id)->value('last_read_id'));
    }

    public function test_revoking_a_token_keeps_its_messages_and_their_agent_name(): void
    {
        $project = Project::factory()->create();
        $owner = User::factory()->create();
        $token = $owner->createToken('builder', [TokenScope::ability($project)])->accessToken;
        $message = ChatMessage::create(['project_id' => $project->id, 'user_id' => $owner->id, 'token_id' => $token->id, 'agent_name' => 'builder', 'sender' => 'agent', 'body' => 'Done']);
        ChatRead::create(['project_id' => $project->id, 'token_id' => $token->id, 'last_read_id' => $message->id]);

        $token->delete();

        $kept = $message->fresh();
        $this->assertNotNull($kept);
        $this->assertNull($kept->token_id);
        $this->assertSame('builder', $kept->agent_name);
        $this->assertSame(0, ChatRead::where('project_id', $project->id)->count());
    }
}
