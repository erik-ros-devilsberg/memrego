import { describe, it, expect, afterEach } from 'vitest';
import { mount } from '@vue/test-utils';
import ImageLightbox from '../ImageLightbox.vue';
import { action } from '../../../../test-find.js';

const images = [
    { id: 1, url: '/api/projects/p/submissions/7/images/1' },
    { id: 2, url: '/api/projects/p/submissions/7/images/2' },
    { id: 3, url: '/api/projects/p/submissions/7/images/3' },
];

// The caller holds the index: a `view` is answered by showing that image.
let wrapper;
function open(index = 0, list = images) {
    wrapper = mount(ImageLightbox, {
        props: { images: list, index, onView: (next) => wrapper.setProps({ index: next }) },
        attachTo: document.body,
    });
    return wrapper;
}
const shown = () => wrapper.find('[role="dialog"] img').attributes('src');
const key = (name) => document.dispatchEvent(new KeyboardEvent('keydown', { key: name }));

describe('ImageLightbox.vue', () => {
    afterEach(() => wrapper?.unmount());

    it('shows the chosen image large, with where it stands', () => {
        open(1);

        expect(shown()).toBe('/api/projects/p/submissions/7/images/2');
        expect(wrapper.text()).toMatch(/2\D+3/);
    });

    it('steps to the next and previous image without closing, the step at an end disabled', async () => {
        open(0);
        expect(action(wrapper, 'previous-image').attributes('disabled')).toBeDefined();
        expect(action(wrapper, 'next-image').attributes('disabled')).toBeUndefined();

        await action(wrapper, 'next-image').trigger('click');
        await action(wrapper, 'next-image').trigger('click');
        expect(shown()).toBe('/api/projects/p/submissions/7/images/3');
        expect(action(wrapper, 'next-image').attributes('disabled')).toBeDefined();
        expect(action(wrapper, 'previous-image').attributes('disabled')).toBeUndefined();

        await action(wrapper, 'previous-image').trigger('click');
        expect(shown()).toBe('/api/projects/p/submissions/7/images/2');
        expect(wrapper.emitted('close')).toBeUndefined();
    });

    it('steps with the arrow keys and closes on Escape', async () => {
        open(0);

        key('ArrowRight');
        await wrapper.vm.$nextTick();
        expect(shown()).toBe('/api/projects/p/submissions/7/images/2');
        key('ArrowLeft');
        key('ArrowLeft');
        await wrapper.vm.$nextTick();
        expect(shown()).toBe('/api/projects/p/submissions/7/images/1');

        key('Escape');
        expect(wrapper.emitted('close')).toHaveLength(1);
    });

    it('closes on the close button and on the backdrop, not on the image', async () => {
        open(0);

        await wrapper.find('[role="dialog"] img').trigger('click');
        expect(wrapper.emitted('close')).toBeUndefined();

        await action(wrapper, 'close').trigger('click');
        await wrapper.find('.modal-overlay').trigger('click');
        expect(wrapper.emitted('close')).toHaveLength(2);
    });

    it('shows no steps or count for a single image', () => {
        open(0, [images[0]]);

        expect(action(wrapper, 'next-image').exists()).toBe(false);
        expect(action(wrapper, 'previous-image').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('of 1');
    });

    it('stops listening to keys once closed', () => {
        open(0);
        wrapper.unmount();
        key('Escape');
        expect(wrapper.emitted('close')).toBeUndefined();
        wrapper = null;
    });
});
