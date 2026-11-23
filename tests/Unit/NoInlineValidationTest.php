<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Each endpoint's rules live in its FormRequest, in one place: no controller
 * or controller trait validates inline. This scans app/Http/Controllers.
 */
class NoInlineValidationTest extends TestCase
{
    public function test_no_controller_validates_inline(): void
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app/Http/Controllers'));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (self::inline(file_get_contents($file->getPathname())) as $line) {
                $found[] = str_replace(dirname(__DIR__, 2).'/', '', $file->getPathname()).":{$line}";
            }
        }

        $this->assertSame([], $found, 'Move the rules into a FormRequest.');
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function samples(): array
    {
        return [
            'request validate' => ['$data = $request->validate([\'a\' => \'required\']);', true],
            'validator make' => ['Validator::make($input, $rules)->validate();', true],
            'this validate' => ['$this->validate($request, $rules);', true],
            'validated' => ['$data = $request->validated();', false],
        ];
    }

    #[DataProvider('samples')]
    public function test_it_tells_inline_validation(string $code, bool $inline): void
    {
        $this->assertSame($inline, self::inline("<?php\n{$code}") !== []);
    }

    /** @return list<int> */
    private static function inline(string $source): array
    {
        $lines = [];
        foreach (explode("\n", $source) as $number => $line) {
            if (preg_match('/->validate\(|Validator::make\(/', $line)) {
                $lines[] = $number + 1;
            }
        }

        return $lines;
    }
}
