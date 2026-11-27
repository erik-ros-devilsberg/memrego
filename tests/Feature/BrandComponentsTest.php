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
        'stack',
        'section-title',
        'menu__item',
        'inline-form',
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
        'page-bar', 'page-bar__title', 'page-bar__fill', 'columns', 'columns--half', 'columns--wide-first',
        'title-row', 'panel-head', 'action-group', 'list-foot', 'prose', 'prose--lead', 'prose-list',
        'stack', 'stack--tight', 'section-title',
        'row--link', 'row--selected', 'row--add', 'row--ready', 'rows--plain', 'row__head',
        'field__input--compact', 'field__choices', 'field__choice', 'inline-form', 'checklist', 'secret', 'secret__value',
        'menu', 'menu__item', 'menu__item--add', 'progress--thin',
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
        $this->assertMatchesRegularExpression('/--primary:\s*var\(--oak-brown\)/', $css);
    }

    public function test_go_is_a_brown_fill_and_no_a_grey_button_with_brown_text(): void
    {
        $css = $this->appCss();

        // Go and no read apart: no orange on buttons, the plain (no) button is
        // light grey with the go colour as its text.
        preg_match('/^\.btn\s*\{([^}]*)\}/m', $css, $m);
        $this->assertNotEmpty($m, '.btn block not found.');
        $this->assertMatchesRegularExpression('/background:\s*var\(--neutral\)/', $m[1]);
        // The go colour as text: the same token in light mode (dark mode lightens it).
        $this->assertMatchesRegularExpression('/color:\s*var\(--primary-ink\)/', $m[1]);
        $this->assertMatchesRegularExpression('/--primary-ink:\s*var\(--primary\)/', $css);
        $this->assertDoesNotMatchRegularExpression('/--neutral:\s*var\(--(pale-oak|rosy-copper)\)/', $css);
    }

    public function test_request_rows_drop_their_pill_at_phone_width(): void
    {
        $mobile = file_get_contents(resource_path('css/mobile.css'));

        preg_match('/@media \(max-width: 40rem\)\s*\{(.*)\}\s*$/s', $mobile, $m);
        $this->assertNotEmpty($m, 'No phone-width block in mobile.css.');
        // The pill in a row's head, and in a split row's end column (its votes stay).
        $this->assertMatchesRegularExpression('/\.row__head > \.badge,\s*\.row--split > \.row__end > \.badge\s*\{\s*display:\s*none;?\s*\}/', $m[1]);
    }

    public function test_a_sideways_tab_bar_keeps_its_scrollbar_under_the_active_underline_on_a_phone(): void
    {
        $modals = (string) file_get_contents(resource_path('css/modals.css'));

        // The scrollbar drew over the active tab's underline: room under the tabs
        // moves it below the line. Hiding it made matters worse.
        preg_match('/@media \(max-width: 40rem\)\s*\{(.*?)\n\}/s', $modals, $m);
        $this->assertNotEmpty($m, 'No phone-width block in modals.css.');
        $this->assertMatchesRegularExpression('/\.tabs\s*\{[^}]*padding-bottom:\s*0\.5rem/', $m[1]);
        $this->assertDoesNotMatchRegularExpression('/scrollbar-width:\s*none|::-webkit-scrollbar/', $modals);
    }

    public function test_a_page_with_an_aside_keeps_its_centre_column_and_puts_the_aside_right(): void
    {
        $layout = (string) file_get_contents(resource_path('css/layout.css'));

        // Centre column as wide as a list page; the aside takes the right-hand space.
        $this->assertMatchesRegularExpression('/\.with-aside\s*\{[^}]*grid-template-columns:\s*minmax\(0,\s*1fr\)\s+minmax\(0,\s*48rem\)\s+minmax\(14rem,\s*1fr\)/', $layout);
        $this->assertMatchesRegularExpression('/\.with-aside__main\s*\{[^}]*grid-column:\s*2/', $layout);
        $this->assertMatchesRegularExpression('/\.with-aside__side\s*\{[^}]*grid-column:\s*3/', $layout);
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
