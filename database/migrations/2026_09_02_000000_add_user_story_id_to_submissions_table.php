<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            // The user story that covers this request, set at triage. Nullable
            // because a submission may be promoted before its story is written,
            // and `nullOnDelete` because the record of what someone asked for
            // must outlive the story that answered it.
            $table->foreignId('user_story_id')
                ->nullable()
                ->after('user_id')
                ->constrained()
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_story_id');
        });
    }
};
