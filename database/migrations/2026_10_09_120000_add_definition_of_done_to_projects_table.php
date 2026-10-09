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
            // The team's Definition of Done: an ordered list of strings. A JSON
            // column takes no default in MariaDB, so existing rows are filled
            // below and the model defaults new ones.
            $table->json('definition_of_done')->nullable()->after('priorities');
        });

        DB::table('projects')->update(['definition_of_done' => '[]']);
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('definition_of_done');
        });
    }
};
