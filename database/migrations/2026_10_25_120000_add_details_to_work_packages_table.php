<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The old free text is the title now; the details are new and empty.
        Schema::table('work_packages', function (Blueprint $table) {
            $table->renameColumn('text', 'title');
        });

        Schema::table('work_packages', function (Blueprint $table) {
            $table->text('description')->nullable()->after('title');
            // An ordered list of {text, done}. A JSON column takes no default in
            // MariaDB, so existing rows are filled below and the model defaults new ones.
            $table->json('checklist')->nullable()->after('description');
            // One of the project's module tags, by name (see projects.module_tags).
            $table->string('module', 100)->nullable()->after('checklist');
        });

        DB::table('work_packages')->update(['checklist' => '[]']);
    }

    public function down(): void
    {
        Schema::table('work_packages', function (Blueprint $table) {
            $table->dropColumn(['description', 'checklist', 'module']);
        });

        Schema::table('work_packages', function (Blueprint $table) {
            $table->renameColumn('title', 'text');
        });
    }
};
