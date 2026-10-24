<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The web app manifest that makes the dashboard installable. It is a static
 * file the web server serves, so it is read from disk rather than requested.
 */
class PwaManifestTest extends TestCase
{
    private function publicPath(string $path): string
    {
        return dirname(__DIR__, 2).'/public/'.ltrim($path, '/');
    }

    private function manifest(): array
    {
        $json = file_get_contents($this->publicPath('manifest.webmanifest'));

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_the_manifest_describes_a_standalone_app_at_the_root(): void
    {
        $manifest = $this->manifest();

        $this->assertSame('Memrego', $manifest['name']);
        $this->assertSame('Memrego', $manifest['short_name']);
        $this->assertSame('/', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $manifest['theme_color']);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $manifest['background_color']);
    }

    public function test_the_manifest_offers_the_icons_an_install_needs(): void
    {
        $icons = collect($this->manifest()['icons']);

        $this->assertNotNull($icons->first(fn ($icon) => $icon['sizes'] === '192x192' && ($icon['purpose'] ?? 'any') === 'any'));
        $this->assertNotNull($icons->first(fn ($icon) => $icon['sizes'] === '512x512' && ($icon['purpose'] ?? 'any') === 'any'));
        $this->assertNotNull($icons->first(fn ($icon) => $icon['sizes'] === '512x512' && ($icon['purpose'] ?? null) === 'maskable'));
    }

    public function test_every_icon_exists_at_its_stated_size(): void
    {
        foreach ($this->manifest()['icons'] as $icon) {
            $file = $this->publicPath($icon['src']);
            $this->assertFileExists($file);

            [$width, $height] = getimagesize($file);
            $this->assertSame($icon['sizes'], "{$width}x{$height}", $icon['src']);
            $this->assertSame('image/png', $icon['type']);
        }
    }

    public function test_the_maskable_icon_is_opaque_to_its_corners(): void
    {
        // A maskable icon is cropped to the platform's shape; a transparent
        // corner would show through as black on Android.
        $icon = collect($this->manifest()['icons'])->firstWhere('purpose', 'maskable');
        $image = imagecreatefrompng($this->publicPath($icon['src']));

        $this->assertSame(0, (imagecolorat($image, 0, 0) >> 24) & 0x7F);
    }

    public function test_the_apple_touch_icon_is_opaque(): void
    {
        // iOS fills a transparent touch icon with black.
        $image = imagecreatefrompng($this->publicPath('icons/apple-touch-icon.png'));

        $this->assertSame([180, 180], [imagesx($image), imagesy($image)]);
        $this->assertSame(0, (imagecolorat($image, 0, 0) >> 24) & 0x7F);
    }
}
