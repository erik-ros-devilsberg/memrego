import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import StoryList from '../StoryList.vue';
import StoryForm from '../StoryForm.vue';

function story(overrides = {}) {
    return {
        id: 1,
        slug: '01-first',
        title: 'First story',
        status: 'backlog',
        up_votes: 0,
        comment_count: 0,
        request_count: 0,
        can: { update: true, delete: true },
        ...overrides,
    };
}

// Answers the stories index with one page; records every URL asked for.
function mockApi({ items = [], canCreate = true, paging = { current_page: 1, last_page: 1, per_page: 10, total: items.length } } = {}) {
    const urls = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        urls.push(url);
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        if ((opts.method ?? 'GET') === 'POST') {
            const body = JSON.parse(opts.body);
            return { ok: true, status: 201, json: async () => ({ data: story({ id: 99, ...body }) }) };
        }
        return { ok: true, status: 200, json: async () => ({ data: items, meta: { can_create: canCreate, ...paging } }) };
    });
    return urls;
}

async function mountList(filters = { status: 'active', q: '', page: 1 }) {
    const wrapper = mount(StoryList, {
        props: { slug: 'kw', filters },
        global: { stubs: { RouterLink: RouterLinkStub } },
    });
    await flushPromises();
    return wrapper;
}

describe('StoryList.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('loads one page with the filters it is given', async () => {
        const urls = mockApi();
        await mountList({ status: 'shaping', q: 'board', page: 2 });

        expect(urls[0]).toBe('/api/projects/kw/stories?status=shaping&q=board&page=2&per_page=10');
    });

    it('sends no status for All statuses', async () => {
        const urls = mockApi();
        await mountList({ status: 'all', q: '', page: 1 });

        expect(urls[0]).toBe('/api/projects/kw/stories?page=1&per_page=10');
    });

    it('a whole row links to the story page and shows the title, pill and meta', async () => {
        mockApi({ items: [story({ status: 'in_sprint', up_votes: 2, comment_count: 1, request_count: 3 })] });
        const wrapper = await mountList();

        const row = wrapper.findAllComponents(RouterLinkStub).find((l) => l.text().includes('First story'));
        expect(row.props('to')).toBe('/projects/kw/stories/01-first');
        expect(row.text()).toContain('In sprint');
        expect(row.text()).toContain('01-first');
        expect(row.text()).toContain('▲ 2');
        expect(row.text()).toContain('1 comment');
        expect(row.text()).toContain('3 requests');
    });

    it('leaves out counts that are zero', async () => {
        mockApi({ items: [story()] });
        const wrapper = await mountList();

        const row = wrapper.findAllComponents(RouterLinkStub).find((l) => l.text().includes('First story'));
        expect(row.text()).not.toContain('comment');
        expect(row.text()).not.toContain('request');
        expect(row.text()).not.toContain('▲');
    });

    it('offers the status filters with Active first and All statuses last', async () => {
        mockApi();
        const wrapper = await mountList();

        const options = wrapper.get('select[aria-label="Filter by status"]').findAll('option').map((o) => o.text());
        expect(options).toEqual(['Active', 'Backlog', 'Shaping', 'In sprint', 'Done', 'Archived', 'All statuses']);
    });

    it('emits a filter change for the status select and the search button', async () => {
        mockApi();
        const wrapper = await mountList();

        await wrapper.get('select[aria-label="Filter by status"]').setValue('archived');
        await wrapper.get('input[aria-label="Search stories"]').setValue('board');
        await wrapper.get('button[aria-label="Search"]').trigger('click');

        expect(wrapper.emitted('update:filters')).toEqual([
            [{ status: 'archived', q: '' }],
            [{ status: 'active', q: 'board' }],
        ]);
    });

    it('pages with Previous and Next, each only where there is somewhere to go', async () => {
        mockApi({ items: [story()], paging: { current_page: 1, last_page: 2, per_page: 10, total: 12 } });
        const wrapper = await mountList();

        expect(wrapper.text()).toContain('1–10 of 12');
        expect(wrapper.find('button[aria-label="Previous page"]').exists()).toBe(false);
        await wrapper.get('button[aria-label="Next page"]').trigger('click');
        expect(wrapper.emitted('update:page')).toEqual([[2]]);
    });

    it('New story is the last card and opens the form; a created story is emitted', async () => {
        mockApi({ items: [story()] });
        const wrapper = await mountList();

        const rows = wrapper.findAll('li');
        expect(rows.at(-1).text()).toContain('New story');
        await rows.at(-1).get('button').trigger('click');

        const form = wrapper.findComponent(StoryForm);
        expect(form.exists()).toBe(true);
        form.vm.$emit('created', story({ slug: '02-new' }));
        expect(wrapper.emitted('created')[0][0].slug).toBe('02-new');
    });

    it('has no New story card without can_create', async () => {
        mockApi({ items: [story()], canCreate: false });
        const wrapper = await mountList();

        expect(wrapper.text()).not.toContain('New story');
    });

    it('offers a reset when a filter matches nothing', async () => {
        mockApi({ items: [] });
        const wrapper = await mountList({ status: 'archived', q: '', page: 1 });

        expect(wrapper.text()).toContain('No stories match.');
        await wrapper.findAll('button').find((b) => b.text() === 'Reset filters').trigger('click');
        expect(wrapper.emitted('update:filters')).toEqual([[{ status: 'active', q: '' }]]);
    });
});
