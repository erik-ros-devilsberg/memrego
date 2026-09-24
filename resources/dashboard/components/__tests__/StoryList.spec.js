import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import StoryList from '../StoryList.vue';
import StoryForm from '../StoryForm.vue';

const routerLinkStub = {
    'router-link': {
        props: ['to'],
        template: '<a :href="to"><slot /></a>',
    },
};

function story(overrides = {}) {
    return {
        id: 1,
        slug: '01-first',
        title: 'First story',
        status: 'backlog',
        can: { update: true, delete: true },
        ...overrides,
    };
}

// A fetch mock that answers the stories index, a POST (echoing the body as a new
// story), and any PATCH with the given handler.
function mockApi({ index = [], canCreate = true, onPatch } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/stories')) {
            return { ok: true, status: 200, json: async () => ({ data: index, meta: { can_create: canCreate } }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        if (method === 'POST') {
            const body = JSON.parse(opts.body);
            return { ok: true, status: 201, json: async () => ({ data: { id: 99, status: 'backlog', can: { update: true, delete: true }, ...body } }) };
        }
        if (method === 'PATCH') {
            return onPatch(url, JSON.parse(opts.body));
        }
        throw new Error(`unexpected ${method} ${url}`);
    });
}

const mountOpts = (props = {}) => ({
    props: { slug: 'kopplr-werkt', ...props },
    global: { stubs: routerLinkStub },
});

describe('StoryList.vue', () => {
    // A primed XSRF cookie so writes skip the /sanctum/csrf-cookie round-trip in tests.
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('hides done and archived stories by default and reveals them via the toggle', async () => {
        global.fetch = mockApi({
            index: [
                story({ id: 1, slug: '01-a', status: 'backlog', title: 'Active one' }),
                story({ id: 2, slug: '02-b', status: 'done', title: 'Done one' }),
                story({ id: 3, slug: '03-c', status: 'archived', title: 'Archived one' }),
            ],
        });
        const wrapper = mount(StoryList, mountOpts());
        await flushPromises();

        expect(wrapper.findAll('.row')).toHaveLength(1);
        expect(wrapper.text()).toContain('Active one');
        expect(wrapper.text()).not.toContain('Done one');

        await wrapper.find('.story-list__toggle input').setValue(true);
        expect(wrapper.findAll('.row')).toHaveLength(3);
        expect(wrapper.text()).toContain('Done one');
        expect(wrapper.text()).toContain('Archived one');
    });

    it('shows the New story button only when can_create is true', async () => {
        global.fetch = mockApi({ index: [story()], canCreate: false });
        const wrapper = mount(StoryList, mountOpts());
        await flushPromises();
        expect(wrapper.findAll('button').some((b) => b.text() === 'New story')).toBe(false);
    });

    it('renders an editable status control for editable stories and plain text otherwise', async () => {
        global.fetch = mockApi({
            index: [
                story({ id: 1, slug: '01-a', can: { update: true, delete: true } }),
                story({ id: 2, slug: '02-b', can: { update: false, delete: false } }),
            ],
        });
        const wrapper = mount(StoryList, mountOpts());
        await flushPromises();

        const rows = wrapper.findAll('.row');
        expect(rows[0].find('select').exists()).toBe(true);
        expect(rows[1].find('select').exists()).toBe(false);
        expect(rows[1].find('.row__status').text()).toContain('backlog');
    });

    it('only offers legal status transitions from the current status', async () => {
        global.fetch = mockApi({ index: [story({ status: 'done', can: { update: true, delete: true } })] });
        const wrapper = mount(StoryList, mountOpts());
        await flushPromises();

        // `done` stories are hidden by default; reveal it to inspect its select.
        await wrapper.find('.story-list__toggle input').setValue(true);
        const options = wrapper.findAll('select option').map((o) => o.element.value);
        // From `done`, only `done` (current, no-op) and `archived` are legal — no reopen inline.
        expect(options).toEqual(['done', 'archived']);
    });

    it('PATCHes a status change and updates the row from the response', async () => {
        const onPatch = vi.fn(async () => ({
            ok: true, status: 200,
            json: async () => ({ data: story({ status: 'shaping' }) }),
        }));
        global.fetch = mockApi({ index: [story({ status: 'backlog' })], onPatch });
        const wrapper = mount(StoryList, mountOpts());
        await flushPromises();

        await wrapper.find('select').setValue('shaping');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledOnce();
        expect(onPatch.mock.calls[0][1]).toEqual({ status: 'shaping' });
        expect(wrapper.find('select').element.value).toBe('shaping');
    });

    it('surfaces an inline error when a status change is rejected', async () => {
        const onPatch = vi.fn(async () => ({
            ok: false, status: 422,
            json: async () => ({ message: 'bad', errors: { status: ['Illegal transition.'] } }),
        }));
        global.fetch = mockApi({ index: [story({ status: 'backlog' })], onPatch });
        const wrapper = mount(StoryList, mountOpts());
        await flushPromises();

        // `shaping` is a legal option from `backlog`; the API still rejects it
        // (e.g. the row was stale) and the message surfaces inline.
        await wrapper.find('select').setValue('shaping');
        await flushPromises();

        expect(wrapper.find('.row__error').text()).toContain('Illegal transition.');
    });

    it('creates a story through the store and appends it to the list', async () => {
        global.fetch = mockApi({ index: [story({ id: 1, slug: '01-a', title: 'Existing' })] });
        const wrapper = mount(StoryList, mountOpts());
        await flushPromises();

        await wrapper.findAll('button').find((b) => b.text() === 'New story').trigger('click');
        expect(wrapper.findComponent(StoryForm).exists()).toBe(true);

        await wrapper.find('input[name="title"]').setValue('Brand new');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        // The store appends the created story; the list reflects it and closes.
        expect(wrapper.text()).toContain('Brand new');
        expect(wrapper.findComponent(StoryForm).exists()).toBe(false);
    });

    it('shows each story comment count next to the votes', async () => {
        global.fetch = mockApi({
            index: [
                story({ id: 1, slug: '01-a', comment_count: 3 }),
                story({ id: 2, slug: '02-b', comment_count: 1 }),
                story({ id: 3, slug: '03-c', comment_count: 0 }),
            ],
        });
        const wrapper = mount(StoryList, mountOpts());
        await flushPromises();

        const rows = wrapper.findAll('li');
        expect(rows[0].text()).toContain('3 comments');
        expect(rows[1].text()).toContain('1 comment');
        expect(rows[1].text()).not.toContain('1 comments');
        expect(rows[2].text()).toContain('0 comments');
    });
});
