import { describe, it, expect, afterEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import PopUp from '../PopUp.vue';
import { action } from '../../../test-find.js';

const open = (options = {}) => mount(PopUp, { props: { title: 'Edit story' }, slots: { default: '<p>Body</p>' }, ...options });
const escape = () => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));

describe('PopUp.vue', () => {
    let opened = [];
    afterEach(() => { opened.forEach((w) => w.unmount()); opened = []; });
    const show = (options) => { const w = open(options); opened.push(w); return w; };

    it('names the dialog by its title and holds the content', () => {
        const dialog = show().get('[role="dialog"]');

        expect(dialog.attributes('aria-modal')).toBe('true');
        expect(dialog.attributes('aria-label')).toBe('Edit story');
        expect(dialog.get('h3').text()).toBe('Edit story');
        expect(dialog.text()).toContain('Body');
    });

    it('keeps the title for screen readers only where the content has no heading', () => {
        const dialog = show({ props: { title: 'Image 1 of 3', heading: false } }).get('[role="dialog"]');

        expect(dialog.find('h3').exists()).toBe(false);
        expect(dialog.attributes('aria-label')).toBe('Image 1 of 3');
    });

    it('closes on Escape, on the close button and on a click outside, not on a click inside', async () => {
        const wrapper = show();

        await wrapper.get('[role="dialog"]').trigger('click');
        expect(wrapper.emitted('close')).toBeUndefined();

        escape();
        await action(wrapper, 'close').trigger('click');
        await wrapper.trigger('click');
        expect(wrapper.emitted('close')).toHaveLength(3);
    });

    it('closes only the top one of two on Escape, then the one below', async () => {
        const below = show();
        const top = show({ props: { title: 'Sure?', role: 'alertdialog' } });

        escape();
        expect(top.emitted('close')).toHaveLength(1);
        expect(below.emitted('close')).toBeUndefined();

        top.unmount();
        await nextTick();
        escape();
        expect(below.emitted('close')).toHaveLength(1);
    });

    it('no longer listens once it is gone', () => {
        const wrapper = open();
        wrapper.unmount();

        escape();
        expect(wrapper.emitted('close')).toBeUndefined();
    });

    it('puts a class or a name given to it on the window itself', () => {
        const wrapper = show({ attrs: { class: 'modal--confirm', 'data-dialog': 'sign-off' } });

        expect(wrapper.get('[data-dialog="sign-off"]').classes()).toEqual(['modal', 'modal--confirm']);
    });
});
