<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Nothing is written past the model: an update or delete on a query (a mass
 * write) skips the model, so nothing is saved through it and nothing is told.
 * This scans app/ for one. A write on a model, or on each model of a fetched
 * collection, is fine.
 */
class NoMassWritesTest extends TestCase
{
    public function test_app_has_no_mass_update_or_delete(): void
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app'));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (self::massWrites(file_get_contents($file->getPathname())) as $line) {
                $found[] = str_replace(dirname(__DIR__, 2).'/', '', $file->getPathname()).":{$line}";
            }
        }

        $this->assertSame([], $found, 'Write through the model instead: fetch the rows and save or delete each one.');
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function samples(): array
    {
        return [
            'mass update on a model query' => ['UserStory::whereIn(\'id\', $ids)->update([\'status\' => $s]);', true],
            'mass delete on a relation' => ['$story->votes()->where(\'user_id\', $id)->delete();', true],
            'a query on the DB facade' => ['DB::table(\'work_packages\')->update([\'status\' => \'open\']);', true],
            'a model update' => ['$story->update([\'status\' => $s]);', false],
            'a model delete' => ['$comment->delete();', false],
            'each fetched model' => ['UserStory::whereIn(\'id\', $ids)->get()->each(fn ($s) => $s->update([\'status\' => $x]));', false],
            'the first match' => ['$story->votes()->where(\'user_id\', $id)->first()?->delete();', false],
            'a disk file' => ['static::disk()->delete($image->path);', false],
        ];
    }

    #[DataProvider('samples')]
    public function test_the_scan_tells_a_mass_write_from_a_model_write(string $code, bool $mass): void
    {
        $this->assertSame($mass, self::massWrites("<?php\n{$code}\n") !== []);
    }

    /**
     * The lines of the code that update or delete on a query rather than a model.
     *
     * @return list<int>
     */
    private static function massWrites(string $code): array
    {
        $lines = [];
        foreach (explode("\n", $code) as $index => $line) {
            if (str_contains($line, 'DB::table(')) {
                $lines[] = $index + 1;
            }
        }

        // A statement whose update or delete is called on the result of a query
        // (a call chain) that never fetched models (get, first, find, each).
        preg_match_all('/[^;{}]*->(update|delete)\(/', $code, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$statement, $offset]) {
            $receiver = substr($statement, 0, strrpos($statement, '->'));
            if (! str_ends_with(rtrim($receiver), ')')) {
                continue; // a variable or a property: a model
            }
            if (preg_match('/->(get|first|firstOrFail|find|findOrFail|each|setRelation|disk|fresh)\(|::disk\(/', $receiver)) {
                continue;
            }
            $lines[] = substr_count(substr($code, 0, $offset + strlen($statement)), "\n") + 1;
        }

        sort($lines);

        return array_values(array_unique($lines));
    }
}
