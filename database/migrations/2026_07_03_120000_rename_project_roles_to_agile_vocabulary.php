<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rename the per-project pivot roles to agile vocabulary so the code speaks the
 * same language as the user stories: team → product-owner, client → stakeholder.
 * `developer` is a new accepted value with no existing rows to convert.
 */
return new class extends Migration
{
    /** Old value => new value. */
    private const RENAMES = [
        'team' => 'product-owner',
        'client' => 'stakeholder',
    ];

    public function up(): void
    {
        foreach (self::RENAMES as $old => $new) {
            DB::table('project_user')->where('role', $old)->update(['role' => $new]);
        }
    }

    public function down(): void
    {
        foreach (self::RENAMES as $old => $new) {
            DB::table('project_user')->where('role', $new)->update(['role' => $old]);
        }
    }
};
