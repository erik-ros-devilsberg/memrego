<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_package_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_package_id')->constrained()->cascadeOnDelete();
            // A deleted author leaves the comment behind, shown as authorless.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body'); // plain text, max 2000 chars (validated)
            $table->timestamps();

            $table->index(['work_package_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_package_comments');
    }
};
