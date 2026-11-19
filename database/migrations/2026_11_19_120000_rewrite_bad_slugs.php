<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Slugs stored before the format rule (App\Support\Slug) are rewritten into it:
 * `Str::slug` of the old value, `<kind>-<id>` when nothing usable is left, and a
 * `-2`, `-3`, ... suffix when the result is taken. Projects are unique across
 * the hub, stories and sprints within their project. Run after the token-scope
 * migration, so a renamed project keeps its agent tokens.
 */
return new class extends Migration
{
    private const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public function up(): void
    {
        $this->rewrite('projects', 'project', null);
        $this->rewrite('user_stories', 'story', 'project_id');
        $this->rewrite('sprints', 'sprint', 'project_id');
    }

    public function down(): void
    {
        // The old slugs were unsafe in URLs; they are not restored.
    }

    private function rewrite(string $table, string $kind, ?string $scope): void
    {
        $columns = $scope === null ? ['id', 'slug'] : ['id', 'slug', $scope];

        DB::table($table)->orderBy('id')->get($columns)->each(function (stdClass $row) use ($table, $kind, $scope) {
            if (preg_match(self::PATTERN, (string) $row->slug) === 1) {
                return;
            }

            $base = Str::slug((string) $row->slug);
            if ($base === '') {
                $base = $kind.'-'.$row->id;
            }

            $slug = $base;
            for ($n = 2; $this->taken($table, $scope, $row, $slug); $n++) {
                $slug = $base.'-'.$n;
            }

            DB::table($table)->where('id', $row->id)->update(['slug' => $slug]);
        });
    }

    private function taken(string $table, ?string $scope, stdClass $row, string $slug): bool
    {
        $query = DB::table($table)->where('slug', $slug)->where('id', '!=', $row->id);
        if ($scope !== null) {
            $query->where($scope, $row->{$scope});
        }

        return $query->exists();
    }
};
