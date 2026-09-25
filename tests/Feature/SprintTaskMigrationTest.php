<?php

namespace Tests\Feature;

use App\Models\Sprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The data migration moves each sprint's JSON `tasks` checklist into
 * `sprint_tasks` rows and drops the column; `down()` rebuilds the JSON. Driven
 * directly: step back to the JSON shape, seed legacy data, then run `up()`.
 */
class SprintTaskMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_09_24_130001_move_sprint_tasks_json_to_table.php');
    }

    public function test_up_moves_json_items_into_rows_and_drops_the_column(): void
    {
        $migration = $this->migration();
        $migration->down(); // back to the legacy JSON column
        $withTasks = Sprint::factory()->create();
        $empty = Sprint::factory()->create();
        DB::table('sprints')->where('id', $withTasks->id)->update(['tasks' => json_encode([
            ['text' => 'First', 'done' => true],
            ['text' => 'Second', 'done' => false],
            ['text' => 'Third'],
        ])]);
        DB::table('sprints')->where('id', $empty->id)->update(['tasks' => null]);

        $migration->up();

        $this->assertFalse(Schema::hasColumn('sprints', 'tasks'));
        $rows = DB::table('sprint_tasks')->where('sprint_id', $withTasks->id)->orderBy('position')->get();
        $this->assertSame(['First', 'Second', 'Third'], $rows->pluck('text')->all());
        $this->assertSame(['done', 'open', 'open'], $rows->pluck('status')->all());
        $this->assertSame([1, 2, 3], $rows->pluck('position')->map(fn ($p) => (int) $p)->all());
        $this->assertSame([null, null, null], $rows->pluck('assignee_id')->all());
        $this->assertSame(0, DB::table('sprint_tasks')->where('sprint_id', $empty->id)->count());
    }

    public function test_down_rebuilds_the_json_checklist_from_rows(): void
    {
        $migration = $this->migration();
        $sprint = Sprint::factory()->create();
        DB::table('sprint_tasks')->insert([
            ['sprint_id' => $sprint->id, 'position' => 2, 'text' => 'Later', 'status' => 'in_progress', 'created_at' => now(), 'updated_at' => now()],
            ['sprint_id' => $sprint->id, 'position' => 1, 'text' => 'Sooner', 'status' => 'done', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $migration->down();

        $this->assertTrue(Schema::hasColumn('sprints', 'tasks'));
        $json = json_decode(DB::table('sprints')->where('id', $sprint->id)->value('tasks'), true);
        $this->assertSame([
            ['text' => 'Sooner', 'done' => true],
            ['text' => 'Later', 'done' => false],
        ], $json);
        $this->assertSame(0, DB::table('sprint_tasks')->count());

        $migration->up(); // leave the schema as the rest of the suite expects
    }
}
