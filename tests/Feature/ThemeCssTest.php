<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The Memrego 2027 theme is two blocks in base.css: the root element's
 * `data-theme="2027"` maps the 2027 palette onto the semantic tokens, light
 * and dark. Components keep reading the tokens, so they follow without a rule
 * of their own, and the original theme's blocks stay as they are.
 */
class ThemeCssTest extends TestCase
{
    /** The semantic colour tokens the 2027 theme sets, light and dark. */
    private const TOKENS = ['--page', '--surface', '--surface-hover', '--surface-solid', '--surface-input', '--overlay', '--ink', '--muted', '--border', '--primary', '--primary-ink', '--neutral', '--flash', '--accent', '--highlight', '--danger', '--danger-ink', '--success'];

    /** The palette and the three contrast variants: the only colours the 2027 blocks paint with. */
    private const PALETTE = [
        '--ultrasonic-blue' => '#5603ad',
        '--lavender-purple' => '#8367c7',
        '--rosy-copper' => '#db504a',
        '--honeydew' => '#edfdf5',
        '--light-green' => '#69f19a',
        '--lavender-tint' => '#b9a7e6',
        '--rosy-copper-deep' => '#c0433d',
        '--light-green-deep' => '#1a7f45',
    ];

    private function base(): string
    {
        return (string) file_get_contents(resource_path('css/base.css'));
    }

    private function block(string $selector): string
    {
        preg_match('/'.preg_quote($selector, '/').'\s*\{([^}]*)\}/', $this->base(), $m);
        $this->assertNotEmpty($m, "No {$selector} block in base.css.");

        return $m[1];
    }

    public function test_the_2027_palette_is_named_once_in_base_css(): void
    {
        $root = $this->block(':root');

        foreach (self::PALETTE as $name => $hex) {
            $this->assertMatchesRegularExpression('/'.preg_quote($name, '/').':\s*'.$hex.';/i', $root, "{$name} is not {$hex}.");
        }
    }

    public function test_the_light_and_dark_blocks_set_every_semantic_colour_token(): void
    {
        foreach ([':root[data-theme="2027"]', ':root[data-theme="2027"][data-colour-mode="dark"]'] as $selector) {
            $block = $this->block($selector);
            foreach (self::TOKENS as $token) {
                $this->assertMatchesRegularExpression('/\s'.preg_quote($token, '/').':/', $block, "{$token} has no value in {$selector}.");
            }
        }
        $dark = $this->block(':root[data-theme="2027"][data-colour-mode="dark"]');
        $this->assertMatchesRegularExpression('/color-scheme:\s*dark/', $dark);
        // Shadows switch in the original dark block; the 2027 dark block keeps them so.
        $this->assertMatchesRegularExpression('/--shadow-modal:/', $dark);
        $this->assertMatchesRegularExpression('/--shadow-card:/', $dark);
    }

    public function test_the_2027_blocks_leave_the_palettes_alone(): void
    {
        foreach ([':root[data-theme="2027"]', ':root[data-theme="2027"][data-colour-mode="dark"]'] as $selector) {
            $block = $this->block($selector);
            foreach ([...array_keys(self::PALETTE), '--pitch-black', '--pale-oak', '--oak-brown', '--sea-green'] as $colour) {
                $this->assertDoesNotMatchRegularExpression('/'.preg_quote($colour, '/').':/', $block, "{$selector} redefines {$colour}.");
            }
            // The original brand (which an admin may restyle) is not the 2027 theme's.
            $this->assertDoesNotMatchRegularExpression('/var\(--(pitch-black|pale-oak|oak-brown|sea-green)\)/', $block, "{$selector} paints with the original brand.");
        }
    }

    public function test_go_is_ultrasonic_blue_and_the_page_honeydew(): void
    {
        $light = $this->block(':root[data-theme="2027"]');
        $dark = $this->block(':root[data-theme="2027"][data-colour-mode="dark"]');

        $this->assertMatchesRegularExpression('/--page:\s*var\(--honeydew\)/', $light);
        $this->assertMatchesRegularExpression('/--primary:\s*var\(--ultrasonic-blue\)/', $light);
        $this->assertMatchesRegularExpression('/--ink:\s*var\(--honeydew\)/', $dark);
        $this->assertMatchesRegularExpression('/--primary-ink:\s*var\(--lavender-tint\)/', $dark);
    }

    public function test_the_original_theme_keeps_its_looks_through_the_new_tokens(): void
    {
        $root = $this->block(':root');

        $this->assertMatchesRegularExpression('/--accent:\s*var\(--primary\)/', $root);
        $this->assertMatchesRegularExpression('/--highlight:\s*var\(--pale-oak\)/', $root);
        $this->assertMatchesRegularExpression('/--danger-ink:\s*var\(--danger\)/', $root);
    }

    public function test_no_component_paints_with_a_brand_colour_directly(): void
    {
        foreach (glob(resource_path('css/*.css')) ?: [] as $file) {
            if (basename($file) === 'base.css') {
                continue;
            }
            $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($file));
            // A brand colour would stay the original's in the 2027 theme.
            $this->assertDoesNotMatchRegularExpression('/var\(--(pitch-black|pale-oak|oak-brown|rosy-copper|sea-green|ultrasonic-blue|lavender-purple|honeydew|light-green)[a-z-]*\)/', $css, basename($file).' uses a brand colour directly.');
        }
    }
}
