<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The installation's DBADB license code (App\Support\LicenseCode); null
     * while unlicensed.
     */
    public function up(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->string('license_code')->nullable()->after('logo_height');
        });
    }

    public function down(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->dropColumn('license_code');
        });
    }
};
