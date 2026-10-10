import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import AcceptStoryDialog from '../AcceptStoryDialog.vue';

const story = { slug: '41-login', title: 'Login' };

const confirmButton = (wrapper) => wrapper.findAll('button').find((b) => b.text() === 'Accept');

describe('AcceptStoryDialog.vue', () => {
    it('lists the Definition of Done and keeps Accept disabled until every item is ticked', async () => {
        const wrapper = mount(AcceptStoryDialog, { props: { story, items: ['Tests pass', 'Docs updated'] } });

        const boxes = wrapper.findAll('input[type="checkbox"]');
        expect(boxes).toHaveLength(2);
        expect(wrapper.text()).toContain('Tests pass');
        expect(wrapper.text()).toContain('Docs updated');
        expect(confirmButton(wrapper).attributes('disabled')).toBeDefined();

        await boxes[0].setValue(true);
        expect(confirmButton(wrapper).attributes('disabled')).toBeDefined();

        await boxes[1].setValue(true);
        expect(confirmButton(wrapper).attributes('disabled')).toBeUndefined();

        await confirmButton(wrapper).trigger('click');
        expect(wrapper.emitted('confirm')).toHaveLength(1);
    });

    it('is a plain confirmation when the project has no Definition of Done', async () => {
        const wrapper = mount(AcceptStoryDialog, { props: { story, items: [] } });

        expect(wrapper.findAll('input[type="checkbox"]')).toHaveLength(0);
        expect(wrapper.text()).toContain('Accept Login as done?');
        expect(confirmButton(wrapper).attributes('disabled')).toBeUndefined();
    });

    it('cancels, and shows a refusal', async () => {
        const wrapper = mount(AcceptStoryDialog, { props: { story, items: [], error: 'Could not accept the story.' } });

        expect(wrapper.find('[role="alert"]').text()).toBe('Could not accept the story.');
        await wrapper.findAll('button').find((b) => b.text() === 'Not yet').trigger('click');
        expect(wrapper.emitted('cancel')).toHaveLength(1);
    });
});
