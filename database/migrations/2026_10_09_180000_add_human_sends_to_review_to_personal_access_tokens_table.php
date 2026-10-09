<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per agent token: while on, the agent may not move a sprint into or out of
     * review; it reports its work done and a human developer sends the sprint to
     * review. On by default, so a new agent starts with a human in the loop; the
     * token's owner turns it off once the agent needs less handholding.
     */
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->boolean('human_sends_to_review')->default(true)->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn('human_sends_to_review');
        });
    }
};
