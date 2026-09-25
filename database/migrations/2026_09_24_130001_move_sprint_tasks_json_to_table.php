<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data migration: each sprint's JSON `tasks` checklist becomes `sprint_tasks`
 * rows (order and text kept; `done: true` → `done`, else `open`; unassigned),
 * then the column is dropped. `down()` rebuilds the JSON from the rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('sprints')->whereNotNull('tasks')->orderBy('id')->each(function (object $sprint) use ($now) {
            $items = json_decode($sprint->tasks, true) ?: [];

            $rows = [];
            foreach (array_values($items) as $i => $item) {
                $rows[] = [
                    'sprint_id' => $sprint->id,
                    'position' => $i + 1,
                    'text' => (string) ($item['text'] ?? ''),
                    'status' => ! empty($item['done']) ? 'done' : 'open',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('sprint_tasks')->insert($rows);
            }
        });

        Schema::table('sprints', function (Blueprint $table) {
            $table->dropColumn('tasks');
        });
    }

    public function down(): void
    {
        Schema::table('sprints', function (Blueprint $table) {
            $table->json('tasks')->nullable()->after('acceptance_criteria');
        });

        DB::table('sprint_tasks')
            ->orderBy('sprint_id')
            ->orderBy('position')
            ->get()
            ->groupBy('sprint_id')
            ->each(function ($tasks, $sprintId) {
                $json = $tasks->map(fn (object $task) => [
                    'text' => $task->text,
                    'done' => $task->status === 'done',
                ])->values()->all();

                DB::table('sprints')->where('id', $sprintId)->update(['tasks' => json_encode($json)]);
            });

        DB::table('sprint_tasks')->delete();
    }
};
