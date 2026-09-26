<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sprints', function (Blueprint $table) {
            // The sprint's timebox. Required on create by the request rules, but
            // nullable here so sprints from before dates existed stay valid.
            $table->date('start_date')->nullable()->after('goal');
            $table->date('end_date')->nullable()->after('start_date');
        });
    }

    public function down(): void
    {
        Schema::table('sprints', function (Blueprint $table) {
            $table->dropColumn(['start_date', 'end_date']);
        });
    }
};
