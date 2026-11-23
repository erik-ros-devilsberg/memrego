<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every API response goes through a Resource that lists its fields: no
 * controller serialises a model whole (`toArray()`), asks a model to present
 * itself, or builds a row by hand. This scans app/Http/Controllers.
 */
class ResponsesThroughResourcesTest extends TestCase
{
    private const PATTERNS = [
        '/->(attributes)?[tT]oArray\(\)/',
        '/->present\(\)/',
        '/->map\(fn \([^)]*\) => \[/',
        "/'data' => \\[/",
    ];

    public function test_no_controller_builds_a_response_by_hand(): void
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app/Http/Controllers'));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (self::handBuilt(file_get_contents($file->getPathname())) as $line) {
                $found[] = str_replace(dirname(__DIR__, 2).'/', '', $file->getPathname()).":{$line}";
            }
        }

        $this->assertSame([], $found, 'Build the response with a Resource that lists its fields.');
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function samples(): array
    {
        return [
            'whole model' => ["return response()->json(['data' => \$story->toArray()]);", true],
            'attributes' => ["\$story->attributesToArray() + ['x' => 1];", true],
            'model presenter' => ['$message->present();', true],
            'hand-built rows' => ['$users->map(fn (User $user) => [', true],
            'literal data' => ["return response()->json(['data' => [", true],
            'a resource' => ['return (new StoryResource($story))->response();', false],
            'resources in a map' => ['$users->map(fn (User $user) => new UserResource($user))', false],
            'a helper that resolves a resource' => ["return response()->json(['data' => \$this->presentRequest(\$request, \$s)]);", false],
        ];
    }

    #[DataProvider('samples')]
    public function test_it_tells_hand_built_from_resource_built(string $code, bool $handBuilt): void
    {
        $this->assertSame($handBuilt, self::handBuilt("<?php\n{$code}") !== []);
    }

    /** @return list<int> */
    private static function handBuilt(string $source): array
    {
        $lines = [];
        foreach (explode("\n", $source) as $number => $line) {
            foreach (self::PATTERNS as $pattern) {
                if (preg_match($pattern, $line)) {
                    $lines[] = $number + 1;
                    break;
                }
            }
        }

        return $lines;
    }
}
