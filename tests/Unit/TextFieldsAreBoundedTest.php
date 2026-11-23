<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every text field has a bound: a rule that takes a string also says how
 * long it may be (`max`), or what it may be (`in`, `exists`, a `regex`, an
 * email, a password rule). Lists say how many items they take. This scans the
 * validation rules in app/Http.
 */
class TextFieldsAreBoundedTest extends TestCase
{
    private const BOUNDS = ['max:', 'in:', 'Rule::in', 'Rule::enum', 'Rule::exists', 'exists:', 'regex:', "'email'", 'Password::', 'current_password', 'size:'];

    public function test_every_text_and_list_rule_in_app_http_is_bounded(): void
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app/Http'));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (self::unbounded(file_get_contents($file->getPathname())) as $line) {
                $found[] = str_replace(dirname(__DIR__, 2).'/', '', $file->getPathname()).":{$line}";
            }
        }

        $this->assertSame([], $found, 'Give each string a max length and each list a max count.');
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function samples(): array
    {
        return [
            'string without max' => ["'body' => ['nullable', 'string'],", true],
            'string with max' => ["'body' => ['nullable', 'string', 'max:2000'],", false],
            'string with in' => ["'role' => ['required', 'string', 'in:a,b'],", false],
            'string with regex' => ["'hex' => ['required', 'string', 'regex:/^#[0-9a-f]{6}$/'],", false],
            'array without max' => ["'items' => ['present', 'array', 'list'],", true],
            'array with max' => ["'items' => ['present', 'array', 'list', 'max:100'],", false],
            'not a rule' => ["\$name = 'string';", false],
        ];
    }

    #[DataProvider('samples')]
    public function test_it_tells_bounded_from_unbounded(string $code, bool $unbounded): void
    {
        $this->assertSame($unbounded ? [1] : [], self::unbounded("<?php\n{$code}") === [] ? [] : [1]);
    }

    /**
     * Line numbers of single-line rules (`'key' => [...]`) that take a string
     * or an array with no bound.
     *
     * @return list<int>
     */
    private static function unbounded(string $source): array
    {
        $lines = [];
        foreach (explode("\n", $source) as $number => $line) {
            if (! preg_match("/'[\\w.*]+'\\s*=>\\s*\\[.*'(string|array)'.*\\]/", $line)) {
                continue;
            }
            $bounded = array_filter(self::BOUNDS, fn (string $bound) => str_contains($line, $bound));
            if ($bounded === []) {
                $lines[] = $number + 1;
            }
        }

        return $lines;
    }
}
