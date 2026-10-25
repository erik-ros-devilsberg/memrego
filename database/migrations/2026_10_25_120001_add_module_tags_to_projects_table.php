<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // The project's module tags: an ordered list of names a work package
            // can carry. Filled below for existing rows, as definition_of_done.
            $table->json('module_tags')->nullable()->after('definition_of_done');
        });

        DB::table('projects')->update(['module_tags' => '[]']);
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('module_tags');
        });
    }
};
