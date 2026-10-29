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

    it('ticks the story\'s acceptance criteria one by one, before the Definition of Done', async () => {
        const withCriteria = { ...story, acceptance_criteria: ['A form', 'An error'] };
        const wrapper = mount(AcceptStoryDialog, { props: { story: withCriteria, items: ['Tests pass'] } });

        expect(wrapper.findAll('legend').map((l) => l.text())).toEqual(['Acceptance criteria', 'Definition of Done']);
        const boxes = wrapper.findAll('input[type="checkbox"]');
        expect(boxes).toHaveLength(3);
        expect(wrapper.findAll('fieldset')[0].text()).toContain('A form');

        await boxes[2].setValue(true);
        await boxes[0].setValue(true);
        expect(confirmButton(wrapper).attributes('disabled')).toBeDefined();

        await boxes[1].setValue(true);
        expect(confirmButton(wrapper).attributes('disabled')).toBeUndefined();
    });

    it('checks the criteria alone when the project has no Definition of Done', async () => {
        const wrapper = mount(AcceptStoryDialog, { props: { story: { ...story, acceptance_criteria: ['A form'] }, items: [] } });

        expect(wrapper.findAll('legend').map((l) => l.text())).toEqual(['Acceptance criteria']);
        expect(confirmButton(wrapper).attributes('disabled')).toBeDefined();
        await wrapper.find('input[type="checkbox"]').setValue(true);
        expect(confirmButton(wrapper).attributes('disabled')).toBeUndefined();
    });

    it('is a plain confirmation when there are no criteria and no Definition of Done', async () => {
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
