<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sprint_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sprint_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position'); // order within the sprint, 1-based
            $table->text('text');
            $table->string('status')->default('open'); // open|in_progress|done (SprintTaskStatus)
            // A deleted user leaves the task unassigned (the User model also
            // reopens any in-progress work before the delete).
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['sprint_id', 'position']);
            $table->index(['assignee_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sprint_tasks');
    }
};
