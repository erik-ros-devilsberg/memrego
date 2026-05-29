<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_stories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('slug'); // kebab-case, often NN-name; unique within project
            $table->string('title');
            $table->text('description')->nullable();          // markdown
            $table->text('acceptance_criteria')->nullable();  // markdown
            $table->string('status')->default('backlog');     // backlog|shaping|in_sprint|done|archived
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_stories');
    }
};
