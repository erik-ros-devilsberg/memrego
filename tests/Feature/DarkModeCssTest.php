<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Dark mode is one block in base.css: the root element's `data-colour-mode`
 * attribute switches every semantic colour token. Components keep reading the
 * tokens, so they follow without a rule of their own.
 */
class DarkModeCssTest extends TestCase
{
    /** The semantic colour tokens that must change in the dark. */
    private const SWITCHED = ['--page', '--surface', '--surface-hover', '--surface-solid', '--surface-input', '--overlay', '--ink', '--muted', '--border', '--neutral', '--primary-ink', '--shadow-modal', '--shadow-card'];

    private function darkBlock(): string
    {
        $base = (string) file_get_contents(resource_path('css/base.css'));
        preg_match('/:root\[data-colour-mode="dark"\]\s*\{([^}]*)\}/', $base, $m);
        $this->assertNotEmpty($m, 'No :root[data-colour-mode="dark"] block in base.css.');

        return $m[1];
    }

    public function test_the_dark_block_switches_every_surface_ink_and_line_token(): void
    {
        $dark = $this->darkBlock();

        foreach (self::SWITCHED as $token) {
            $this->assertMatchesRegularExpression('/'.preg_quote($token, '/').':/', $dark, "{$token} has no dark value.");
        }
        // Native controls (scrollbars, date pickers) follow too.
        $this->assertMatchesRegularExpression('/color-scheme:\s*dark/', $dark);
    }

    public function test_the_page_stays_on_the_brand_and_the_brand_colours_are_left_alone(): void
    {
        $dark = $this->darkBlock();

        // The installation's pitch black is the dark page, so a brand keeps its face.
        $this->assertMatchesRegularExpression('/--page:\s*var\(--pitch-black\)/', $dark);
        foreach (['--pitch-black', '--pale-oak', '--rosy-copper', '--oak-brown'] as $brand) {
            $this->assertDoesNotMatchRegularExpression('/'.preg_quote($brand, '/').':/', $dark, "{$brand} is the installation's: dark mode leaves it.");
        }
    }
}
