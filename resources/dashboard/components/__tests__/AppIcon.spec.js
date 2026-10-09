import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import AppIcon, { ICON_NAMES } from '../AppIcon.vue';
import IconButton from '../IconButton.vue';

describe('AppIcon.vue', () => {
    it('has the shared icon set', () => {
        expect(ICON_NAMES).toEqual(
            expect.arrayContaining(['edit', 'delete', 'remove', 'archive', 'search', 'previous', 'next', 'add', 'link', 'reopen']),
        );
    });

    it.each(ICON_NAMES)('renders the %s glyph as a decorative svg', (name) => {
        const wrapper = mount(AppIcon, { props: { name } });
        const svg = wrapper.find('svg');

        expect(svg.exists()).toBe(true);
        expect(svg.attributes('aria-hidden')).toBe('true');
        expect(svg.element.children.length).toBeGreaterThan(0);
    });

    it('rejects a name outside the set', () => {
        expect(AppIcon.props.name.validator('nope')).toBe(false);
    });
});

describe('IconButton.vue', () => {
    it('labels itself through aria-label and title', () => {
        const wrapper = mount(IconButton, { props: { icon: 'edit', label: 'Edit story' } });
        const button = wrapper.find('button');

        expect(button.attributes('type')).toBe('button');
        expect(button.attributes('aria-label')).toBe('Edit story');
        expect(button.attributes('title')).toBe('Edit story');
        expect(button.find('svg').exists()).toBe(true);
    });

    it('passes clicks and extra attributes through', async () => {
        const wrapper = mount(IconButton, {
            props: { icon: 'next', label: 'Next page' },
            attrs: { disabled: true, 'data-test': 'next' },
        });
        const button = wrapper.find('button');

        expect(button.attributes('disabled')).toBeDefined();
        expect(button.attributes('data-test')).toBe('next');

        button.element.disabled = false;
        await button.trigger('click');
        expect(wrapper.emitted('click')).toHaveLength(1);
    });
});
