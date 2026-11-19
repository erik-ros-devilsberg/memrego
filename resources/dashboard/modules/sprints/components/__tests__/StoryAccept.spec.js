import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import StoryAccept from '../StoryAccept.vue';
import { useStoriesStore } from '../../../stories/stores/stories.js';

const story = { id: 41, slug: '41-login', title: 'Login', status: 'in_sprint' };
const button = (scope, label) => scope.findAll('button').find((b) => b.text() === label);

function mountAccept(respond, props = {}) {
    global.fetch = vi.fn(async () => respond());
    useStoriesStore().project = 'kw';
    return mount(StoryAccept, { props: { story, definitionOfDone: ['Tests pass'], ...props }, attachTo: document.body });
}

describe('StoryAccept.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    it('accepts through the Definition of Done check; the stories store takes the accepted story', async () => {
        const wrapper = mountAccept(() => ({ ok: true, status: 200, json: async () => ({ data: { ...story, status: 'done' } }) }));

        const accept = button(wrapper, 'Accept');
        expect(accept.classes()).not.toContain('btn--primary');
        await accept.trigger('click');
        const dialog = wrapper.find('[role="dialog"]');
        expect(dialog.text()).toContain('Tests pass');
        expect(global.fetch).not.toHaveBeenCalled();

        await dialog.find('input[type="checkbox"]').setValue(true);
        await button(dialog, 'Accept').trigger('click');
        await flushPromises();

        expect(global.fetch.mock.calls.at(-1)[0]).toBe('/api/projects/kw/stories/41-login/accept');
        // What was ticked goes along, for the server to record.
        expect(JSON.parse(global.fetch.mock.calls.at(-1)[1].body)).toEqual({ criteria: [], definition_of_done: [true] });
        expect(useStoriesStore().find(41).status).toBe('done');
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });

    it('keeps the dialog open with the refusal when accepting fails', async () => {
        const wrapper = mountAccept(() => ({ ok: false, status: 403, json: async () => ({ message: 'no' }) }), { definitionOfDone: [] });

        await button(wrapper, 'Accept').trigger('click');
        await button(wrapper.find('[role="dialog"]'), 'Accept').trigger('click');
        await flushPromises();

        expect(wrapper.find('[role="dialog"] [role="alert"]').text()).toBe('Could not accept the story. Please try again.');
        expect(useStoriesStore().find(41)).toBeNull();
    });
});

describe('StoryAccept.vue without a Definition of Done', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    it('still asks before it accepts', async () => {
        const wrapper = mountAccept(() => ({ ok: true, status: 200, json: async () => ({ data: { ...story, status: 'done' } }) }), { definitionOfDone: [] });

        await button(wrapper, 'Accept').trigger('click');

        expect(global.fetch).not.toHaveBeenCalled();
        expect(wrapper.find('[role="dialog"]').text()).toContain('Accept Login as done?');
        await button(wrapper.find('[role="dialog"]'), 'Accept').trigger('click');
        await flushPromises();
        expect(useStoriesStore().find(41).status).toBe('done');
    });
});

describe('StoryAccept.vue once accepted', () => {
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    it('reads Accepted and cannot be clicked again', async () => {
        const wrapper = mountAccept(() => ({}), { story: { ...story, status: 'done' } });
        const b = wrapper.get('button');

        expect(b.text()).toBe('Accepted');
        expect(b.attributes('disabled')).toBeDefined();
        await b.trigger('click');
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });

    it('turns into Accepted after accepting', async () => {
        const wrapper = mountAccept(() => ({ ok: true, status: 200, json: async () => ({ data: { ...story, status: 'done' } }) }), { definitionOfDone: [] });

        await button(wrapper, 'Accept').trigger('click');
        await button(wrapper.find('[role="dialog"]'), 'Accept').trigger('click');
        await flushPromises();
        // Its parent passes the stories store's row, which the accept updated.
        await wrapper.setProps({ story: useStoriesStore().find(41) });

        expect(wrapper.get('button').text()).toBe('Accepted');
    });
});

describe('StoryAccept.vue emphasis', () => {
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    it('is a plain button: it repeats on every ready row, so it is not the area\'s one primary', () => {
        const wrapper = mountAccept(() => ({}));
        expect(button(wrapper, 'Accept').classes()).not.toContain('btn--primary');
    });
});
