import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import SprintCloseDialog from '../SprintCloseDialog.vue';

const sprint = {
    name: 'Calm dashboard',
    stories: [
        { slug: 'ready', title: 'Ready story', status: 'in_sprint' },
        { slug: 'open', title: 'Unfinished story', status: 'in_sprint' },
        { slug: 'done', title: 'Accepted story', status: 'done' },
    ],
};

const mountDialog = (props = {}) => mount(SprintCloseDialog, {
    props: { slug: 'kw', sprint, readySlugs: ['ready'], definitionOfDone: [], ...props },
});
const row = (wrapper, text) => wrapper.findAll('li').find((li) => li.text().includes(text));

describe('SprintCloseDialog.vue', () => {
    it('lists the stories that go back to the backlog, with Accept on each ready one', () => {
        const wrapper = mountDialog();

        expect(wrapper.text()).toContain('go back to the backlog');
        expect(row(wrapper, 'Ready story').findComponent({ name: 'StoryAccept' }).exists()).toBe(true);
        expect(row(wrapper, 'Unfinished story').findComponent({ name: 'StoryAccept' }).exists()).toBe(false);
        expect(row(wrapper, 'Accepted story')).toBeUndefined();
        expect(wrapper.text()).toContain('Accept the ready ones first');
    });

    it('passes an acceptance on to the page', () => {
        const wrapper = mountDialog();

        wrapper.findComponent({ name: 'StoryAccept' }).vm.$emit('accepted', { slug: 'ready', status: 'done' });
        expect(wrapper.emitted('accepted')[0][0]).toEqual({ slug: 'ready', status: 'done' });
    });

    it('says nothing about accepting when no story is ready', () => {
        const wrapper = mountDialog({ readySlugs: [] });

        expect(wrapper.findComponent({ name: 'StoryAccept' }).exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Accept the ready ones first');
    });
});
