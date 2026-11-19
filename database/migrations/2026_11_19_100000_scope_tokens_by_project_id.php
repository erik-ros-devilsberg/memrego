<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Agent tokens were scoped by `project:<slug>`; they are now scoped by
 * `project:<id>`. Each slug scope becomes the id of the project that holds that
 * slug now; a slug no project holds is dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('projects')->pluck('id', 'slug');

        DB::table('personal_access_tokens')->orderBy('id')->each(function (object $token) use ($ids) {
            $abilities = json_decode((string) $token->abilities, true);
            if (! is_array($abilities)) {
                return;
            }

            $scoped = [];
            foreach ($abilities as $ability) {
                if (! is_string($ability) || ! str_starts_with($ability, 'project:')) {
                    continue;
                }
                $key = substr($ability, strlen('project:'));
                if (ctype_digit($key)) {
                    $scoped[] = $ability;
                } elseif (isset($ids[$key])) {
                    $scoped[] = 'project:'.$ids[$key];
                }
            }

            DB::table('personal_access_tokens')->where('id', $token->id)
                ->update(['abilities' => json_encode(array_values(array_unique($scoped)))]);
        });
    }

    public function down(): void
    {
        $slugs = DB::table('projects')->pluck('slug', 'id');

        DB::table('personal_access_tokens')->orderBy('id')->each(function (object $token) use ($slugs) {
            $abilities = json_decode((string) $token->abilities, true);
            if (! is_array($abilities)) {
                return;
            }

            $scoped = [];
            foreach ($abilities as $ability) {
                if (is_string($ability) && preg_match('/^project:(\d+)$/', $ability, $m) === 1 && isset($slugs[(int) $m[1]])) {
                    $scoped[] = 'project:'.$slugs[(int) $m[1]];
                }
            }

            DB::table('personal_access_tokens')->where('id', $token->id)
                ->update(['abilities' => json_encode($scoped)]);
        });
    }
};
