import { describe, it, expect, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import SprintCloseDialog from '../SprintCloseDialog.vue';
import { useSprintsStore } from '../../stores/sprints.js';

const sprint = { name: 'Calm dashboard', stories: [{ id: 1, outcome: null }, { id: 2, outcome: null }, { id: 3, outcome: null }] };
const stories = [
    { id: 1, slug: 'ready', title: 'Ready story', status: 'in_sprint' },
    { id: 2, slug: 'open', title: 'Unfinished story', status: 'in_sprint' },
    { id: 3, slug: 'done', title: 'Accepted story', status: 'done' },
];

const mountDialog = (props = {}) => mount(SprintCloseDialog, {
    props: { sprint, stories, readySlugs: ['ready'], definitionOfDone: [], ...props },
});
const row = (wrapper, text) => wrapper.findAll('li').find((li) => li.text().includes(text));

describe('SprintCloseDialog.vue', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        useSprintsStore().show('close');
    });

    it('lists the stories that go back to the backlog, with Accept on each ready one', () => {
        const wrapper = mountDialog();

        expect(wrapper.text()).toContain('go back to the backlog');
        expect(row(wrapper, 'Ready story').findComponent({ name: 'StoryAccept' }).exists()).toBe(true);
        expect(row(wrapper, 'Unfinished story').findComponent({ name: 'StoryAccept' }).exists()).toBe(false);
        expect(row(wrapper, 'Accepted story')).toBeUndefined();
        expect(wrapper.text()).toContain('Accept the ready ones first');
    });

    it('leaves a story out once it is accepted', async () => {
        const wrapper = mountDialog();

        await wrapper.setProps({ stories: stories.map((s) => (s.slug === 'ready' ? { ...s, status: 'done' } : s)) });

        expect(row(wrapper, 'Ready story')).toBeUndefined();
    });

    it('says nothing about accepting when no story is ready', () => {
        const wrapper = mountDialog({ readySlugs: [] });

        expect(wrapper.findComponent({ name: 'StoryAccept' }).exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Accept the ready ones first');
    });

    it('shows the store\'s last failure, and closes through the store', async () => {
        const store = useSprintsStore();
        store.fail('Could not sign off the sprint. Please try again.');
        const wrapper = mountDialog();

        expect(wrapper.get('[role="alert"]').text()).toBe('Could not sign off the sprint. Please try again.');
        await wrapper.findAll('button').find((b) => b.text() === 'Keep open').trigger('click');
        expect(store.dialog).toBeNull();
    });
});
