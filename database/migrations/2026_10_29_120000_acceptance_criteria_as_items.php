<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A story's acceptance criteria become an ordered list of strings, like the
 * Definition of Done: the markdown text is split one line per item, list
 * markers and checkboxes dropped, blank lines skipped. `down()` writes the
 * items back as a markdown list.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('user_stories')->orderBy('id')->each(function (object $story) {
            DB::table('user_stories')->where('id', $story->id)
                ->update(['acceptance_criteria' => json_encode($this->items($story->acceptance_criteria))]);
        });

        // A JSON column takes no default in MariaDB: every row is filled above
        // and the model defaults new ones.
        Schema::table('user_stories', function (Blueprint $table) {
            $table->json('acceptance_criteria')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('user_stories', function (Blueprint $table) {
            $table->text('acceptance_criteria')->nullable()->change();
        });

        DB::table('user_stories')->orderBy('id')->each(function (object $story) {
            DB::table('user_stories')->where('id', $story->id)
                ->update(['acceptance_criteria' => $this->text(json_decode((string) $story->acceptance_criteria, true) ?: [])]);
        });
    }

    /**
     * @return list<string>
     */
    public function items(?string $text): array
    {
        $items = [];
        foreach (preg_split('/\R/', (string) $text) ?: [] as $line) {
            // `- `, `* `, `+ `, `1. `, `1) `, then an optional `[ ]` / `[x]`.
            $item = trim((string) preg_replace('/^\s*(?:[-*+]|\d+[.)])?\s*(?:\[[ xX]\]\s*)?/', '', $line));
            if ($item !== '') {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @param  list<string>  $items
     */
    public function text(array $items): ?string
    {
        return $items === [] ? null : '- '.implode("\n- ", $items);
    }
};
