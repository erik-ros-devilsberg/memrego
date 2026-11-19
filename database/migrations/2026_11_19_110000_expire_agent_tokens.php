<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Agent tokens now expire a year after minting. Tokens minted before that had
 * no expiry: they keep working and get a year from the upgrade.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('personal_access_tokens')->whereNull('expires_at')->update(['expires_at' => now()->addYear()]);
    }

    public function down(): void
    {
        // The tokens that had no expiry cannot be told apart afterwards: leave them dated.
    }
};
