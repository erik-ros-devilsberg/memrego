<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sprint tasks are work packages now. Rows, keys and indexes carry over.
        Schema::rename('sprint_tasks', 'work_packages');
    }

    public function down(): void
    {
        Schema::rename('work_packages', 'sprint_tasks');
    }
};
