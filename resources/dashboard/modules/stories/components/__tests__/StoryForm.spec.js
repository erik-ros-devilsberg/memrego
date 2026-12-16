import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import StoryForm from '../StoryForm.vue';
import { useStoriesStore } from '../../stores/stories.js';
import { action } from '../../../../test-find.js';

// The stories store holds the project's stories.
function openProject() {
    const store = useStoriesStore();
    store.project = 'kopplr-werkt';
    return store;
}

describe('StoryForm.vue', () => {
    let store;
    beforeEach(() => {
        document.cookie = 'XSRF-TOKEN=test-token';
        store = openProject();
    });
    afterEach(() => vi.restoreAllMocks());

    it('auto-suggests the slug from the title until the slug is edited by hand', async () => {
        const wrapper = mount(StoryForm);

        await wrapper.find('input[name="title"]').setValue('My First Story!');
        expect(wrapper.find('input[name="slug"]').element.value).toBe('my-first-story');

        // Once the user edits the slug, it stops tracking the title.
        await wrapper.find('input[name="slug"]').setValue('custom-slug');
        await wrapper.find('input[name="title"]').setValue('Totally Different');
        expect(wrapper.find('input[name="slug"]').element.value).toBe('custom-slug');
    });

    it('POSTs the form, applies the story and says it is saved', async () => {
        const created = { id: 7, slug: 'my-story', title: 'My story', status: 'backlog' };
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true, status: 201, json: async () => ({ data: created }),
        });
        global.fetch = fetchMock;

        const wrapper = mount(StoryForm);
        await wrapper.find('input[name="title"]').setValue('My story');
        await wrapper.find('textarea[name="description"]').setValue('Body');
        const add = action(wrapper, 'add-item');
        await add.trigger('click');
        await add.trigger('click');
        await wrapper.findAll('input[name="criterion"]')[0].setValue('Works');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        const [url, opts] = fetchMock.mock.calls.find((c) => (c[1]?.method) === 'POST');
        expect(url).toBe('/api/projects/kopplr-werkt/stories');
        const body = JSON.parse(opts.body);
        expect(body).toMatchObject({ title: 'My story', slug: 'my-story', description: 'Body', status: 'backlog' });
        expect(body.acceptance_criteria).toEqual(['Works']);

        expect(wrapper.emitted().saved[0]).toEqual([created]);
        expect(store.find(7)).toEqual(created);
    });

    it('has no status field: a new story starts in the backlog', () => {
        const wrapper = mount(StoryForm);
        expect(wrapper.find('select[name="status"]').exists()).toBe(false);
    });

    it('renders inline validation errors on a 422', async () => {
        global.fetch = vi.fn().mockResolvedValue({
            ok: false, status: 422,
            json: async () => ({ message: 'invalid', errors: { slug: ['The slug has already been taken.'] } }),
        });

        const wrapper = mount(StoryForm);
        await wrapper.find('input[name="title"]').setValue('Dup');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(wrapper.find('.field__error').text()).toContain('already been taken');
        expect(wrapper.emitted().saved).toBeUndefined();
    });
});
