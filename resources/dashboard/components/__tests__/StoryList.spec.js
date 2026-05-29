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

// A fetch mock that answers the stories index and any PATCH with given payloads.
function mockApi({ index = [], canCreate = true, onPatch } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/stories')) {
            return { ok: true, status: 200, json: async () => ({ data: index, meta: { can_create: canCreate } }) };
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

        expect(wrapper.findAll('.story-row')).toHaveLength(1);
        expect(wrapper.text()).toContain('Active one');
        expect(wrapper.text()).not.toContain('Done one');

        await wrapper.find('.story-list__toggle input').setValue(true);
        expect(wrapper.findAll('.story-row')).toHaveLength(3);
        expect(wrapper.text()).toContain('Done one');
        expect(wrapper.text()).toContain('Archived one');
    });

    it('shows the New story button only when can_create is true', async () => {
        global.fetch = mockApi({ index: [story()], canCreate: false });
        const wrapper = mount(StoryList, mountOpts());
        await flushPromises();
        expect(wrapper.find('.story-list__new').exists()).toBe(false);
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

        const rows = wrapper.findAll('.story-row');
        expect(rows[0].find('select.story-row__status-select').exists()).toBe(true);
        expect(rows[1].find('select.story-row__status-select').exists()).toBe(false);
        expect(rows[1].find('.story-row__status').text()).toContain('backlog');
    });

    it('only offers legal status transitions from the current status', async () => {
        global.fetch = mockApi({ index: [story({ status: 'done', can: { update: true, delete: true } })] });
        const wrapper = mount(StoryList, mountOpts());
        await flushPromises();

        // `done` stories are hidden by default; reveal it to inspect its select.
        await wrapper.find('.story-list__toggle input').setValue(true);
        const options = wrapper.findAll('select.story-row__status-select option').map((o) => o.element.value);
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

        await wrapper.find('select.story-row__status-select').setValue('shaping');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledOnce();
        expect(onPatch.mock.calls[0][1]).toEqual({ status: 'shaping' });
        expect(wrapper.find('.story-row__status-select').element.value).toBe('shaping');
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
        await wrapper.find('select.story-row__status-select').setValue('shaping');
        await flushPromises();

        expect(wrapper.find('.story-row__error').text()).toContain('Illegal transition.');
    });

    it('opens the new-story form and appends a created story to the list', async () => {
        global.fetch = mockApi({ index: [story({ id: 1, slug: '01-a', title: 'Existing' })] });
        const wrapper = mount(StoryList, mountOpts());
        await flushPromises();

        await wrapper.find('.story-list__new').trigger('click');
        const form = wrapper.findComponent(StoryForm);
        expect(form.exists()).toBe(true);

        form.vm.$emit('created', story({ id: 2, slug: '02-b', title: 'Brand new' }));
        await flushPromises();

        expect(wrapper.text()).toContain('Brand new');
        expect(wrapper.findComponent(StoryForm).exists()).toBe(false); // modal closed
    });
});
