<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // Prose framing that sits above the story/sprint layer — the *why*,
            // not the work. Both nullable markdown text, no lifecycle.
            $table->text('goals')->nullable()->after('repo_url');
            $table->text('priorities')->nullable()->after('goals');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['goals', 'priorities']);
        });
    }
};
