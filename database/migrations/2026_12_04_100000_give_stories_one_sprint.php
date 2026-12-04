<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A story is in one sprint at most: the `sprint_story` pivot (and its close
 * outcome) becomes `user_stories.sprint_id`. A story linked to several sprints
 * keeps one, by keep().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_stories', function (Blueprint $table) {
            $table->foreignId('sprint_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
        });

        DB::table('sprint_story')
            ->join('sprints', 'sprints.id', '=', 'sprint_story.sprint_id')
            ->get(['sprint_story.user_story_id', 'sprint_story.sprint_id', 'sprint_story.outcome', 'sprints.status'])
            ->groupBy('user_story_id')
            ->each(function ($links, $storyId) {
                $sprintId = $this->keep($links->all());
                if ($sprintId !== null) {
                    DB::table('user_stories')->where('id', $storyId)->update(['sprint_id' => $sprintId]);
                }
            });

        Schema::drop('sprint_story');
    }

    public function down(): void
    {
        Schema::create('sprint_story', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sprint_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_story_id')->constrained()->cascadeOnDelete();
            $table->string('outcome')->nullable();
            $table->timestamps();

            $table->unique(['sprint_id', 'user_story_id']);
        });

        DB::table('user_stories')->whereNotNull('sprint_id')->orderBy('id')->get(['id', 'sprint_id'])
            ->each(fn ($story) => DB::table('sprint_story')->insert([
                'sprint_id' => $story->sprint_id,
                'user_story_id' => $story->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        Schema::table('user_stories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sprint_id');
        });
    }

    /**
     * The sprint a story keeps: the running one (in progress or review),
     * otherwise the newest proposed one, otherwise the newest. Links the story
     * already left are skipped: returned when its sprint closed, or in a
     * cancelled sprint. Null when none is left.
     *
     * @param  array<int, stdClass>  $links  rows with `sprint_id`, the sprint's `status` and the link's `outcome`
     */
    public function keep(array $links): ?int
    {
        $links = collect($links)
            ->reject(fn ($link) => $link->outcome === 'returned' || $link->status === 'cancelled')
            ->sortByDesc('sprint_id');

        $link = $links->first(fn ($link) => in_array($link->status, ['in_progress', 'review'], true))
            ?? $links->first(fn ($link) => $link->status === 'proposed')
            ?? $links->first();

        return $link === null ? null : (int) $link->sprint_id;
    }
};
