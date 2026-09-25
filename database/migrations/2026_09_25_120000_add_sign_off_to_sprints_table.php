<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sprints', function (Blueprint $table) {
            // Who accepted the finished sprint, and when: the sign-off that moves
            // it from `review` to `done`, mirroring approved_by/approved_at.
            // `nullOnDelete` so removing a user keeps the sprint's history.
            $table->foreignId('signed_off_by')
                ->nullable()
                ->after('approved_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('signed_off_at')->nullable()->after('signed_off_by');
        });
    }

    public function down(): void
    {
        Schema::table('sprints', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signed_off_by');
            $table->dropColumn('signed_off_at');
        });
    }
};
