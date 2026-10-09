<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The project's Definition of Done replaces sprint criteria. The old data is
     * discarded on purpose; down() restores only the empty column.
     */
    public function up(): void
    {
        Schema::table('sprints', function (Blueprint $table) {
            $table->dropColumn('acceptance_criteria');
        });
    }

    public function down(): void
    {
        Schema::table('sprints', function (Blueprint $table) {
            $table->json('acceptance_criteria')->nullable()->after('end_date');
        });
    }
};
