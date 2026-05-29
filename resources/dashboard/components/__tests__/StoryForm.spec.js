import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import StoryForm from '../StoryForm.vue';

const mountOpts = { props: { slug: 'kopplr-werkt' } };

describe('StoryForm.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('auto-suggests the slug from the title until the slug is edited by hand', async () => {
        const wrapper = mount(StoryForm, mountOpts);

        await wrapper.find('input[name="title"]').setValue('My First Story!');
        expect(wrapper.find('input[name="slug"]').element.value).toBe('my-first-story');

        // Once the user edits the slug, it stops tracking the title.
        await wrapper.find('input[name="slug"]').setValue('custom-slug');
        await wrapper.find('input[name="title"]').setValue('Totally Different');
        expect(wrapper.find('input[name="slug"]').element.value).toBe('custom-slug');
    });

    it('shows an escaped live preview of the description markdown', async () => {
        const wrapper = mount(StoryForm, mountOpts);

        await wrapper.find('textarea[name="description"]').setValue('Hello <b>world</b>');

        const preview = wrapper.find('.story-form__preview');
        expect(preview.text()).toContain('Hello <b>world</b>');
        expect(preview.find('b').exists()).toBe(false); // not rendered as real HTML
    });

    it('POSTs the form and emits created + close on success', async () => {
        const created = { id: 7, slug: 'my-story', title: 'My story', status: 'backlog' };
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true, status: 201, json: async () => ({ data: created }),
        });
        global.fetch = fetchMock;

        const wrapper = mount(StoryForm, mountOpts);
        await wrapper.find('input[name="title"]').setValue('My story');
        await wrapper.find('textarea[name="description"]').setValue('Body');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        const [url, opts] = fetchMock.mock.calls.find((c) => (c[1]?.method) === 'POST');
        expect(url).toBe('/api/projects/kopplr-werkt/stories');
        const body = JSON.parse(opts.body);
        expect(body).toMatchObject({ title: 'My story', slug: 'my-story', description: 'Body', status: 'backlog' });

        expect(wrapper.emitted().created[0]).toEqual([created]);
        expect(wrapper.emitted().close).toBeTruthy();
    });

    it('renders inline validation errors on a 422 and stays open', async () => {
        global.fetch = vi.fn().mockResolvedValue({
            ok: false, status: 422,
            json: async () => ({ message: 'invalid', errors: { slug: ['The slug has already been taken.'] } }),
        });

        const wrapper = mount(StoryForm, mountOpts);
        await wrapper.find('input[name="title"]').setValue('Dup');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(wrapper.find('.story-form__error').text()).toContain('already been taken');
        expect(wrapper.emitted().created).toBeUndefined();
        expect(wrapper.emitted().close).toBeUndefined();
    });
});
