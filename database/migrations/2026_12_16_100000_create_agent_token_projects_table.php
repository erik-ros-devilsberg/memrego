<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The projects an agent token reaches, each with its own "human sends to review"
 * setting. This replaces the token's `project:<id>` abilities and its single
 * setting; every project on a token takes over the setting the token had.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_token_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('token_id')->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->boolean('human_sends_to_review')->default(true);
            $table->unique(['token_id', 'project_id']);
        });

        $projects = DB::table('projects')->pluck('id')->flip();

        DB::table('personal_access_tokens')->orderBy('id')->each(function (object $token) use ($projects) {
            $abilities = json_decode((string) $token->abilities, true);
            $ids = [];
            foreach (is_array($abilities) ? $abilities : [] as $ability) {
                if (is_string($ability) && preg_match('/^project:(\d+)$/', $ability, $m) === 1 && $projects->has((int) $m[1])) {
                    $ids[(int) $m[1]] = true;
                }
            }

            DB::table('agent_token_projects')->insert(array_map(fn (int $id) => [
                'token_id' => $token->id,
                'project_id' => $id,
                'human_sends_to_review' => $token->human_sends_to_review,
            ], array_keys($ids)));
        });

        DB::table('personal_access_tokens')->update(['abilities' => '[]']);

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn('human_sends_to_review');
        });
    }

    /**
     * Back to one setting per token: on when it was on for any of its projects.
     */
    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->boolean('human_sends_to_review')->default(true)->after('description');
        });

        $rows = DB::table('agent_token_projects')->orderBy('project_id')->get()->groupBy('token_id');

        foreach ($rows as $tokenId => $projects) {
            DB::table('personal_access_tokens')->where('id', $tokenId)->update([
                'abilities' => json_encode($projects->map(fn (object $row) => 'project:'.$row->project_id)->values()->all()),
                'human_sends_to_review' => $projects->contains(fn (object $row) => (bool) $row->human_sends_to_review),
            ]);
        }

        Schema::drop('agent_token_projects');
    }
};
