<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            // A deleted author leaves the comment behind, shown as authorless.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body'); // plain text, max 2000 chars (validated)
            // Set only when the author edits the body, so "edited" is explicit
            // rather than inferred from updated_at.
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            // Serves the newest-first listing per request.
            $table->index(['submission_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_comments');
    }
};
