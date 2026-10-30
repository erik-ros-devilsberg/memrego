<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Addresses are stored lowercased from now on; bring existing ones in line. The users
// table's case-insensitive unique index means no two rows can collide on lowercasing.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereRaw('email <> LOWER(email) COLLATE utf8mb4_bin')
            ->update(['email' => DB::raw('LOWER(email)')]);
    }

    public function down(): void
    {
        // The original capitalisation is not kept.
    }
};
