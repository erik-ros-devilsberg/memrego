<?php

namespace Tests\Feature\Migrations;

use App\Models\Project;
use App\Models\User;
use App\Support\TokenScope;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The upgrade from `project:<id>` abilities to `agent_token_projects`. It changes
 * the schema, which a transaction cannot undo, hence DatabaseMigrations.
 */
class AgentTokenProjectsTest extends TestCase
{
    use DatabaseMigrations;

    public function test_the_upgrade_keeps_projects_and_setting_and_rolls_back(): void
    {
        $owner = User::factory()->create();
        [$a, $b] = [Project::factory()->create(), Project::factory()->create()];
        $migration = require database_path('migrations/2026_12_16_100000_create_agent_token_projects_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('agent_token_projects'));

        $on = $owner->createToken('on', ["project:{$a->id}", "project:{$b->id}", 'project:999999'])->accessToken;
        $off = $owner->createToken('off', ["project:{$b->id}"])->accessToken;
        DB::table('personal_access_tokens')->where('id', $off->id)->update(['human_sends_to_review' => false]);

        $migration->up();

        $this->assertSame([$a->id, $b->id], TokenScope::projectIds($on));
        $this->assertTrue(TokenScope::humanSendsToReview($on, $a));
        $this->assertTrue(TokenScope::humanSendsToReview($on, $b));
        $this->assertSame([$b->id], TokenScope::projectIds($off));
        $this->assertFalse(TokenScope::humanSendsToReview($off, $b));

        $migration->down();

        $rows = DB::table('personal_access_tokens')->orderBy('id')->get();
        $this->assertSame(["project:{$a->id}", "project:{$b->id}"], json_decode($rows[0]->abilities, true));
        $this->assertSame(1, (int) $rows[0]->human_sends_to_review);
        $this->assertSame(["project:{$b->id}"], json_decode($rows[1]->abilities, true));
        $this->assertSame(0, (int) $rows[1]->human_sends_to_review);

        $migration->up();
    }
}
