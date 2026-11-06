<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repositories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('url');
            $table->string('default_branch');
            $table->timestamps();

            $table->unique(['project_id', 'name']);
        });

        Schema::table('work_packages', function (Blueprint $table) {
            $table->foreignId('repository_id')->nullable()->after('user_story_id')->constrained()->nullOnDelete();
        });

        // No data moves: repositories are added by hand.
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('repo_url');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('repo_url')->nullable();
        });

        Schema::table('work_packages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('repository_id');
        });

        Schema::dropIfExists('repositories');
    }
};
