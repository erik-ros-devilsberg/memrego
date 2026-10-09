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

    /**
     * The shared building blocks the reworked pages lay out with (the mockups'
     * PROPOSED rules, moved into the system). Each must exist once so a page
     * story only arranges them.
     */
    private const SHARED_PRIMITIVES = [
        'page-width', 'page-bar', 'page-bar__title', 'columns', 'columns--half', 'columns--wide-first',
        'sticky', 'title-row', 'panel-head', 'action-group', 'list-foot', 'prose', 'prose-list',
        'row--link', 'row--selected', 'row--add', 'rows--plain', 'row__body--clamp',
        'field__input--compact', 'form__actions--apart',
        'btn--icon', 'btn--label',
        'stats', 'stat', 'stat--tile', 'stat--attention', 'progress', 'progress__fill',
        'account-menu', 'account-menu__panel',
    ];

    public function test_shared_layout_primitives_are_defined(): void
    {
        $css = $this->appCss();

        foreach (self::SHARED_PRIMITIVES as $class) {
            $this->assertMatchesRegularExpression(
                '/\.'.preg_quote($class, '/').'[\s,{:]/',
                $css,
                "Shared primitive .{$class} is not defined."
            );
        }
    }

    public function test_primary_button_wears_the_brand_colour_not_success(): void
    {
        $css = $this->appCss();

        $this->assertMatchesRegularExpression('/\.btn--primary\s*\{\s*background:\s*var\(--primary\)/', $css);
        $this->assertMatchesRegularExpression('/--primary:\s*var\(--rosy-copper\)/', $css);
    }

    public function test_badges_are_outlined_not_filled(): void
    {
        preg_match('/\.badge\s*\{([^}]*)\}/', $this->appCss(), $m);

        $this->assertNotEmpty($m, '.badge block not found.');
        $this->assertMatchesRegularExpression('/background:\s*transparent/', $m[1], 'A badge has no fill.');
        $this->assertMatchesRegularExpression('/border:\s*1px solid/', $m[1], 'A badge is outlined.');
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
