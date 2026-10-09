<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Guards the brand visual foundation: the one typeface (Inter) and the logo
 * are present, base.css carries the brand palette, and no non-brand fallback
 * hex literals linger in the hub stylesheets. These are file-content checks —
 * they need no database, only the repository on disk.
 */
class BrandFoundationTest extends TestCase
{
    /** The one typeface, Inter (variable), with its OFL licence. */
    private const FONT_FILES = [
        'InterVariable.woff2',
        'Inter-LICENSE.txt',
    ];

    /** The typefaces the dashboard used before it settled on Inter alone. */
    private const RETIRED_FONTS = ['Lemon Milk', 'Open Sans', 'Streetag', 'LEMONMILK', 'OpenSans'];

    /** The brand palette: name => value. */
    private const PALETTE = [
        '--pitch-black' => '#14110f',
        '--pale-oak' => '#d9c5b2',
        '--cerulean' => '#397390',
        '--rosy-copper' => '#db504a',
    ];

    /**
     * Generic gray/green/pink hexes an earlier light build used as var()
     * fallbacks. None of these are brand colors, so none may survive.
     */
    private const NON_BRAND_HEXES = [
        '#6b7280', '#374151', '#9aa5b1', '#c026d3',
        '#10b981', '#166534', '#475569', '#fbfcfd',
    ];

    public function test_all_brand_font_files_are_present(): void
    {
        foreach (self::FONT_FILES as $file) {
            $this->assertFileExists(
                public_path('fonts/'.$file),
                "Missing brand font file: {$file}"
            );
        }
    }

    public function test_memrego_logos_are_present(): void
    {
        foreach (['memrego-logo-256x256.webp', 'memrego-logo-756x756.webp'] as $file) {
            $this->assertFileExists(public_path("logo/{$file}"), "Missing logo: {$file}");
        }
    }

    public function test_base_css_tokens_match_the_brand(): void
    {
        $css = $this->baseCss();

        $this->assertStringNotContainsString(
            '--forest-green',
            $css,
            'Non-brand token --forest-green must be removed.'
        );
        $this->assertMatchesRegularExpression(
            '/--sea-green:\s*#058C42/i',
            $css,
            '--sea-green must be the brand value #058C42.'
        );
        foreach (self::PALETTE as $name => $value) {
            $this->assertMatchesRegularExpression(
                '/'.preg_quote($name, '/').':\s*'.preg_quote($value, '/').'\b/i',
                $css,
                "{$name} must be the brand value {$value}."
            );
        }
        foreach (['--indigo-ink', '--petal-frost'] as $retired) {
            $this->assertStringNotContainsString($retired, $css, "The retired {$retired} must be gone.");
        }
        $this->assertMatchesRegularExpression('/--ink:\s*var\(--pitch-black\)/', $css, 'Text is pitch black.');
        $this->assertMatchesRegularExpression('/--font:[^;]*Inter/i', $css, '--font must resolve to Inter.');
    }

    public function test_one_typeface_inter_and_nothing_else(): void
    {
        $this->assertMatchesRegularExpression(
            "/@font-face\s*\{[^}]*font-family:\s*'Inter';[^}]*InterVariable\.woff2/s",
            $this->baseCss(),
            'Missing the Inter @font-face.'
        );
        $this->assertSame(1, substr_count($this->appCss(), '@font-face'), 'Inter is the only @font-face.');

        foreach (self::RETIRED_FONTS as $font) {
            $this->assertStringNotContainsString($font, $this->appCss(), "Retired typeface {$font} is still referenced.");
        }
        foreach (['LEMONMILK-Light.otf', 'OpenSans-VariableFont_wdth,wght.ttf', 'Streetag-Regular.ttf'] as $file) {
            $this->assertFileDoesNotExist(public_path('fonts/'.$file));
        }
    }

    public function test_stylesheets_carry_no_non_brand_hex_literals(): void
    {
        $css = $this->baseCss()."\n".$this->appCss();

        foreach (self::NON_BRAND_HEXES as $hex) {
            $this->assertStringNotContainsStringIgnoringCase(
                $hex,
                $css,
                "Non-brand hex literal {$hex} must be removed in favour of a brand token."
            );
        }
    }

    private function baseCss(): string
    {
        return file_get_contents(resource_path('css/base.css'));
    }

    /** Every dashboard partial concatenated — the hex scan must cover them all. */
    private function appCss(): string
    {
        $files = glob(resource_path('css/*.css'));

        return implode("\n", array_map('file_get_contents', $files));
    }
}
