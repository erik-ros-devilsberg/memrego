import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import StoryEdit from '../StoryEdit.vue';
import StoryComments from '../../components/StoryComments.vue';

// Mock the router so we can assert navigation after a delete.
const { pushMock } = vi.hoisted(() => ({ pushMock: vi.fn() }));
vi.mock('vue-router', () => ({ useRouter: () => ({ push: pushMock }) }));

function story(overrides = {}) {
    return {
        id: 1,
        slug: '01-first',
        title: 'First story',
        description: 'Body',
        acceptance_criteria: '- works',
        status: 'backlog',
        can: { update: true, delete: true },
        ...overrides,
    };
}

// Answer the show GET, and route PATCH/DELETE through the provided handlers.
function mockApi({ show, onPatch, onDelete } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET') {
            return { ok: true, status: 200, json: async () => ({ data: show }) };
        }
        if (method === 'PATCH') return onPatch(url, JSON.parse(opts.body));
        if (method === 'DELETE') return onDelete(url);
        throw new Error(`unexpected ${method} ${url}`);
    });
}

const mountOpts = { props: { slug: 'kopplr-werkt', storySlug: '01-first' } };

describe('StoryEdit.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; pushMock.mockClear(); });
    afterEach(() => vi.restoreAllMocks());

    it('populates the form from the loaded story', async () => {
        global.fetch = mockApi({ show: story() });
        const wrapper = mount(StoryEdit, mountOpts);
        await flushPromises();

        expect(wrapper.find('input[name="title"]').element.value).toBe('First story');
        expect(wrapper.find('textarea[name="description"]').element.value).toBe('Body');
        expect(wrapper.find('select[name="status"]').element.value).toBe('backlog');
    });

    it('renders read-only without edit controls when the user cannot update', async () => {
        global.fetch = mockApi({ show: story({ can: { update: false, delete: false } }) });
        const wrapper = mount(StoryEdit, mountOpts);
        await flushPromises();

        const labels = wrapper.findAll('button').map((b) => b.text());
        expect(wrapper.find('input[name="title"]').exists()).toBe(false);
        expect(labels).not.toContain('Save');
        expect(labels).not.toContain('Delete');
        expect(wrapper.text()).toContain('First story');
    });

    it('saves changed fields via PATCH and shows a saved confirmation', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 200, json: async () => ({ data: story({ title: body.title }) }),
        }));
        global.fetch = mockApi({ show: story(), onPatch });
        const wrapper = mount(StoryEdit, mountOpts);
        await flushPromises();

        await wrapper.find('input[name="title"]').setValue('Edited title');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(onPatch.mock.calls[0][1]).toMatchObject({ title: 'Edited title' });
        expect(wrapper.find('[role="status"]').text()).toContain('Saved');
    });

    it('shows inline validation errors on a 422', async () => {
        const onPatch = vi.fn(async () => ({
            ok: false, status: 422,
            json: async () => ({ message: 'bad', errors: { slug: ['The slug has already been taken.'] } }),
        }));
        global.fetch = mockApi({ show: story(), onPatch });
        const wrapper = mount(StoryEdit, mountOpts);
        await flushPromises();

        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(wrapper.find('.field__error').text()).toContain('already been taken');
    });

    it('deletes only after confirmation and navigates back to the stories page', async () => {
        const onDelete = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: story({ status: 'archived' }) }) }));
        global.fetch = mockApi({ show: story(), onDelete });
        const wrapper = mount(StoryEdit, mountOpts);
        await flushPromises();

        const byText = (t) => wrapper.findAll('button').find((b) => b.text() === t);

        // First click asks for confirmation, does not delete yet.
        await byText('Delete').trigger('click');
        expect(onDelete).not.toHaveBeenCalled();

        await byText('Yes, delete').trigger('click');
        await flushPromises();

        expect(onDelete).toHaveBeenCalledOnce();
        expect(pushMock).toHaveBeenCalledWith('/projects/kopplr-werkt/stories');
    });
    it('mounts the comments panel for this story, for editors and read-only viewers alike', async () => {
        for (const can of [{ update: true, delete: true }, { update: false, delete: false }]) {
            global.fetch = mockApi({ show: story({ can }) });
            const wrapper = mount(StoryEdit, mountOpts);
            await flushPromises();

            const panel = wrapper.findComponent(StoryComments);
            expect(panel.exists()).toBe(true);
            expect(panel.props()).toEqual({ slug: 'kopplr-werkt', storySlug: '01-first' });
            wrapper.unmount();
        }
    });

    it('does not mount the comments panel when the story is inaccessible', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 404, json: async () => ({}) });
        const wrapper = mount(StoryEdit, mountOpts);
        await flushPromises();

        expect(wrapper.findComponent(StoryComments).exists()).toBe(false);
    });
});
