<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Guards the dark re-theme of the dashboard components: the form-control and
 * action classes the Vue components reference are actually defined, no light
 * surface literals linger, and the modal overlay uses the brand value.
 * File-content checks — no database needed.
 */
class BrandComponentsTest extends TestCase
{
    /**
     * Classes the .vue templates use that were previously undefined. Every one
     * must now exist as a selector so nothing renders unstyled.
     */
    private const REQUIRED_CLASSES = [
        'field__label',
        'field__input',
        'field__select',
        'btn',
        'card',
        'row',
        'modal',
        'story-edit__form',
        'sprint-detail__form',
        'auth-card',
    ];

    public function test_all_referenced_form_control_classes_are_defined(): void
    {
        $css = $this->appCss();

        foreach (self::REQUIRED_CLASSES as $class) {
            $this->assertMatchesRegularExpression(
                '/\.'.preg_quote($class, '/').'[\s,{:]/',
                $css,
                "CSS class .{$class} is used by a component but not defined."
            );
        }
    }

    public function test_no_light_surface_literals_remain(): void
    {
        $css = $this->appCss();

        // Cards, rows and modals must sit on brand tokens, not hardcoded white.
        $this->assertDoesNotMatchRegularExpression(
            '/background:\s*#fff(fff)?\b/i',
            $css,
            'A hardcoded white surface (#fff) must be replaced with a brand token.'
        );
    }

    public function test_modal_overlay_uses_the_brand_value(): void
    {
        $this->assertStringContainsString(
            'rgba(10, 10, 16, 0.9)',
            $this->appCss(),
            'The modal overlay must use the brand overlay value rgba(10, 10, 16, 0.9).'
        );
    }

    public function test_dashboard_cards_use_one_shared_card_class(): void
    {
        $css = $this->appCss();

        // A single shared `.card` block, not a bespoke `.project-card`.
        $this->assertMatchesRegularExpression('/\.card\s*\{/', $css, 'A shared `.card` rule must exist.');
        $this->assertDoesNotMatchRegularExpression(
            '/\.project-card/',
            $css,
            'The bespoke `.project-card` class must be removed in favour of `.card`.'
        );

        // The card reads as a raised panel: has a background, no border.
        preg_match('/\.card\s*\{([^}]*)\}/', $css, $m);
        $this->assertNotEmpty($m, '.card block not found.');
        $this->assertStringContainsString('background', $m[1], '.card must set a distinct background.');
        // No visible border — `border-radius` is fine, a `border[...]:` declaration is not.
        $this->assertDoesNotMatchRegularExpression(
            '/border(-(top|right|bottom|left|style|width|color))?\s*:/',
            $m[1],
            '.card must have no border.'
        );
    }

    public function test_kind_badge_css_is_gone(): void
    {
        $this->assertDoesNotMatchRegularExpression(
            '/badge--(brand|agentic|oss|internal)/',
            $this->appCss(),
            'The kind badge CSS must be removed with the kind field (story 21).'
        );
    }

    /**
     * The dashboard CSS is a flat set of per-concern partials imported by
     * app.css. Concatenate them all so these guards see every rule regardless
     * of which partial it lives in.
     */
    private function appCss(): string
    {
        $files = glob(resource_path('css/*.css'));

        return implode("\n", array_map('file_get_contents', $files));
    }
}
