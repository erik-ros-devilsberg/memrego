<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sign-off became closing the sprint: same who-and-when record, new name.
        Schema::table('sprints', function (Blueprint $table) {
            $table->renameColumn('signed_off_by', 'closed_by');
            $table->renameColumn('signed_off_at', 'closed_at');
        });
    }

    public function down(): void
    {
        Schema::table('sprints', function (Blueprint $table) {
            $table->renameColumn('closed_by', 'signed_off_by');
            $table->renameColumn('closed_at', 'signed_off_at');
        });
    }
};
