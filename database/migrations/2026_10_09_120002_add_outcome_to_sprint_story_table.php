<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sprint_story', function (Blueprint $table) {
            // Set when the sprint closes: `accepted` or `returned` (to the backlog).
            // Null while the sprint is open, and for sprints closed before this existed.
            $table->string('outcome')->nullable()->after('user_story_id');
        });
    }

    public function down(): void
    {
        Schema::table('sprint_story', function (Blueprint $table) {
            $table->dropColumn('outcome');
        });
    }
};
