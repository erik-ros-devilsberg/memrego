<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// `projects.kind` was removed by editing the original create migration
// (commit 4b306bf), so databases created before that still carry it as a
// required column without a default, and every project insert fails there.
// Drop it where it exists; a database that never had it is left alone.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('projects', 'kind')) {
            Schema::table('projects', function (Blueprint $table) {
                $table->dropColumn('kind');
            });
        }
    }

    public function down(): void
    {
        // Not restored: the column has no meaning in the current model.
    }
};
