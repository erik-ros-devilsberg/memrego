<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A comment written by an agent names the agent, as a chat message does: the
 * token that wrote it (`token_id`, nulled when the token is revoked) and the
 * agent's name (`agent_name`, the token's name, kept after a revoke).
 */
return new class extends Migration
{
    private const TABLES = ['story_comments', 'submission_comments', 'work_package_comments', 'roadmap_comments', 'milestone_comments'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('token_id')->nullable()->after('user_id')->constrained('personal_access_tokens')->nullOnDelete();
                $table->string('agent_name')->nullable()->after('token_id');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('token_id');
                $table->dropColumn('agent_name');
            });
        }
    }
};
