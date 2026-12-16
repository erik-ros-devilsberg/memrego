<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who accepted which version of the DBADB licence, and when (make:admin).
     * The email is kept as text: it outlives the account.
     */
    public function up(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->timestamp('license_accepted_at')->nullable()->after('license_date');
            $table->string('license_version', 16)->nullable()->after('license_accepted_at');
            $table->string('license_accepted_by')->nullable()->after('license_version');
        });
    }

    public function down(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->dropColumn(['license_accepted_at', 'license_version', 'license_accepted_by']);
        });
    }
};
