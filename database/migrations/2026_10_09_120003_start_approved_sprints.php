<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * `approved` is no longer a sprint status: approving a plan starts the
     * sprint. Existing approved sprints become in progress. down() is a no-op:
     * an in-progress sprint can't be told apart from one that was approved.
     */
    public function up(): void
    {
        DB::table('sprints')->where('status', 'approved')->update(['status' => 'in_progress']);
    }

    public function down(): void
    {
        //
    }
};
