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
        'checklist__remove',
        'checklist__toggle',
        'story-row__status-cell',
        'story-row__status-select',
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

    private function appCss(): string
    {
        return file_get_contents(resource_path('css/app.css'));
    }
}
