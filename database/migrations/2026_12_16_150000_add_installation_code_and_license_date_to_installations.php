<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The code a licence is bought for, made once (Installation::withCode()),
     * and the licence's date, which its code is signed with.
     */
    public function up(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->string('installation_code', 6)->nullable()->after('logo_height');
            $table->date('license_date')->nullable()->after('license_code');
        });
    }

    public function down(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->dropColumn(['installation_code', 'license_date']);
        });
    }
};
