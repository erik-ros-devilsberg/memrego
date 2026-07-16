<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Guards the brand-dark visual foundation: brand fonts and logo are present,
 * base.css is dark-first with correct brand tokens, and no non-brand fallback
 * hex literals linger in the hub stylesheets. These are file-content checks —
 * they need no database, only the repository on disk.
 */
class BrandFoundationTest extends TestCase
{
    /** The five brand font files, per the Devilsberg brand guide. */
    private const FONT_FILES = [
        'LEMONMILK-Light.otf',
        'LEMONMILK-Medium.otf',
        'LEMONMILK-Bold.otf',
        'OpenSans-VariableFont_wdth,wght.ttf',
        'Streetag-Regular.ttf',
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

    public function test_white_logo_is_present(): void
    {
        $this->assertFileExists(
            public_path('logo/devilsberg-logo-2023-minimal-white.png'),
            'Missing the white Devilsberg logo.'
        );
    }

    public function test_base_css_is_dark_first(): void
    {
        $css = $this->baseCss();

        // The body must be Onyx with Ghost White text — the brand's dark-first default.
        $this->assertMatchesRegularExpression(
            '/body\s*\{[^}]*background-color:\s*var\(--onyx\)/s',
            $css,
            'body background is not var(--onyx).'
        );
        $this->assertMatchesRegularExpression(
            '/body\s*\{[^}]*color:\s*var\(--ghost-white\)/s',
            $css,
            'body text colour is not var(--ghost-white).'
        );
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
        $this->assertMatchesRegularExpression(
            '/--font-body:[^;]*Open Sans/i',
            $css,
            '--font-body must resolve to Open Sans.'
        );
    }

    public function test_base_css_declares_all_brand_font_faces(): void
    {
        $css = $this->baseCss();

        // Lemon Milk at three weights.
        foreach (['300', '500', '700'] as $weight) {
            $this->assertMatchesRegularExpression(
                "/font-family:\s*'Lemon Milk';[^}]*font-weight:\s*{$weight}/s",
                $css,
                "Missing Lemon Milk @font-face at weight {$weight}."
            );
        }
        $this->assertStringContainsString("'Open Sans'", $css, 'Missing Open Sans @font-face.');
        $this->assertStringContainsString("'Streetag'", $css, 'Missing Streetag @font-face.');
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
