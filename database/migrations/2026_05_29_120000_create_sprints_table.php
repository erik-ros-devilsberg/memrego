<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sprints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('slug'); // kebab-case, unique within project
            $table->string('name');
            $table->text('goal')->nullable();
            $table->json('acceptance_criteria')->nullable(); // list of {text, done}
            $table->json('tasks')->nullable();               // list of {text, done}
            $table->text('risks')->nullable();
            $table->string('status')->default('proposed');   // proposed|approved|in_progress|done|cancelled
            $table->foreignId('shaped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sprints');
    }
};
