import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import SprintCloseDialog from '../SprintCloseDialog.vue';
import { useSprintsStore } from '../../stores/sprints.js';
import { useStoriesStore } from '../../../stories/stores/stories.js';
import { action } from '../../../../test-find.js';

const sprint = { name: 'Calm dashboard', stories: [{ id: 1 }, { id: 2 }, { id: 3 }] };
const stories = [
    { id: 1, slug: 'ready', title: 'Ready story', status: 'in_sprint', acceptance_criteria: ['A form'] },
    { id: 2, slug: 'open', title: 'Unfinished story', status: 'in_sprint' },
    { id: 3, slug: 'done', title: 'Accepted story', status: 'done' },
];

const mountDialog = (props = {}) => mount(SprintCloseDialog, {
    props: { sprint, stories, readySlugs: ['ready'], definitionOfDone: [], ...props },
});
const row = (wrapper, text) => wrapper.findAll('li').find((li) => li.text().includes(text));
const respond = (status, body) => { global.fetch = vi.fn(async () => ({ ok: status < 400, status, json: async () => body })); };

describe('SprintCloseDialog.vue', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        useSprintsStore().show('close');
        useStoriesStore().project = 'kw';
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => { vi.restoreAllMocks(); });

    it('lists the stories not accepted, with Back to the backlog on each and Accept on each ready one', () => {
        const wrapper = mountDialog();

        expect(action(row(wrapper, 'Ready story'), 'accept').exists()).toBe(true);
        expect(action(row(wrapper, 'Ready story'), 'back-to-the-backlog').exists()).toBe(true);
        expect(action(row(wrapper, 'Unfinished story'), 'accept').exists()).toBe(false);
        expect(action(row(wrapper, 'Unfinished story'), 'back-to-the-backlog').exists()).toBe(true);
        expect(row(wrapper, 'Accepted story')).toBeUndefined();
    });

    it('sends a story back to the backlog at once, with no second dialog', async () => {
        respond(200, { data: { ...stories[1], status: 'backlog' }, sprints: [] });
        const wrapper = mountDialog();

        await action(row(wrapper, 'Unfinished story'), 'back-to-the-backlog').trigger('click');
        await flushPromises();

        const [url, opts] = global.fetch.mock.calls.at(-1);
        expect(url).toBe('/api/projects/kw/stories/open/sprint');
        expect(opts.method).toBe('PUT');
        expect(JSON.parse(opts.body)).toEqual({ sprint: null });
        expect(useStoriesStore().find(2).status).toBe('backlog');
        expect(wrapper.findAll('[role="dialog"]')).toHaveLength(1);

        // The sprint no longer lists it, so its parent passes it no more.
        await wrapper.setProps({ stories: stories.filter((s) => s.slug !== 'open') });
        expect(row(wrapper, 'Unfinished story')).toBeUndefined();
    });

    it('shows the refusal in the row when sending a story back fails', async () => {
        respond(422, { message: 'no' });
        const wrapper = mountDialog();
        const open = row(wrapper, 'Unfinished story');

        await action(open, 'back-to-the-backlog').trigger('click');
        await flushPromises();

        expect(open.find('[role="alert"]').text()).toBe('Could not move the story. Please try again.');
        expect(useStoriesStore().find(2)).toBeNull();
    });

    it('closes from the same dialog once nothing is left to decide', () => {
        const wrapper = mountDialog({ stories: [stories[2]] });

        expect(wrapper.findAll('li')).toHaveLength(0);
        expect(action(wrapper, 'sign-off').attributes('disabled')).toBeUndefined();
    });

    it('accepts in place: the checklist unfolds in the row, Accept enabled once all is ticked, no second dialog', async () => {
        respond(200, { data: { ...stories[0], status: 'done' } });
        const wrapper = mountDialog({ definitionOfDone: ['Tests pass'] });
        const ready = row(wrapper, 'Ready story');

        await action(ready, 'accept').trigger('click');

        expect(wrapper.findAll('[role="dialog"]')).toHaveLength(1);
        expect(ready.findAll('fieldset')).toHaveLength(2);
        const boxes = ready.findAll('input[type="checkbox"]');
        expect(boxes).toHaveLength(2);
        expect(action(ready, 'accept').attributes('disabled')).toBeDefined();
        expect(row(wrapper, 'Unfinished story').findAll('input').length).toBe(0);

        await boxes[0].setValue(true);
        expect(action(ready, 'accept').attributes('disabled')).toBeDefined();
        await boxes[1].setValue(true);
        expect(action(ready, 'accept').attributes('disabled')).toBeUndefined();
        expect(global.fetch).not.toHaveBeenCalled();

        await action(ready, 'accept').trigger('click');
        await flushPromises();

        expect(global.fetch.mock.calls.at(-1)[0]).toBe('/api/projects/kw/stories/ready/accept');
        expect(JSON.parse(global.fetch.mock.calls.at(-1)[1].body)).toEqual({ criteria: [true], definition_of_done: [true] });
        expect(useStoriesStore().find(1).status).toBe('done');
    });

    it('folds the checklist away with Not yet', async () => {
        const wrapper = mountDialog({ definitionOfDone: ['Tests pass'] });
        const ready = row(wrapper, 'Ready story');

        await action(ready, 'accept').trigger('click');
        await action(ready, 'not-yet').trigger('click');

        expect(ready.findAll('input[type="checkbox"]')).toHaveLength(0);
        expect(action(ready, 'accept').exists()).toBe(true);
    });

    it('accepts at once when there is nothing to tick', async () => {
        respond(200, { data: { ...stories[0], status: 'done', acceptance_criteria: [] } });
        const wrapper = mountDialog({ stories: stories.map((s) => ({ ...s, acceptance_criteria: [] })) });

        await action(row(wrapper, 'Ready story'), 'accept').trigger('click');
        await flushPromises();

        expect(global.fetch.mock.calls.at(-1)[0]).toBe('/api/projects/kw/stories/ready/accept');
        expect(useStoriesStore().find(1).status).toBe('done');
    });

    it('shows the refusal in the row when accepting fails', async () => {
        respond(403, { message: 'no' });
        const wrapper = mountDialog({ stories: stories.map((s) => ({ ...s, acceptance_criteria: [] })) });
        const ready = row(wrapper, 'Ready story');

        await action(ready, 'accept').trigger('click');
        await flushPromises();

        expect(ready.find('[role="alert"]').text()).toBe('Could not accept the story. Please try again.');
        expect(useStoriesStore().find(1)).toBeNull();
    });

    it('leaves a story out once it is accepted', async () => {
        const wrapper = mountDialog();

        await wrapper.setProps({ stories: stories.map((s) => (s.slug === 'ready' ? { ...s, status: 'done' } : s)) });

        expect(row(wrapper, 'Ready story')).toBeUndefined();
    });

    it('offers no Accept when no story is ready', () => {
        const wrapper = mountDialog({ readySlugs: [] });

        expect(action(wrapper, 'accept').exists()).toBe(false);
    });

    it('shows the store\'s last failure, and closes through the store', async () => {
        const store = useSprintsStore();
        store.fail('Could not sign off the sprint. Please try again.');
        const wrapper = mountDialog();

        expect(wrapper.get('[role="alert"]').text()).toBe('Could not sign off the sprint. Please try again.');
        await action(wrapper, 'keep-open').trigger('click');
        expect(store.dialog).toBeNull();
    });
});
