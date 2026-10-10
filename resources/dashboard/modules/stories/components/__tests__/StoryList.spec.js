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

// The open story's body is StorySummary; a stub shows which one is open.
const summaryStub = { props: ['slug', 'story'], template: '<div class="summary-stub">{{ story.slug }}</div>' };

async function mountList(filters = { status: 'active', q: '', page: 1 }, selected = null) {
    const wrapper = mount(StoryList, {
        props: { slug: 'kw', filters, selected },
        global: { stubs: { RouterLink: RouterLinkStub, StorySummary: summaryStub } },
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

    it('a whole row opens the story in place and shows the title, pill and meta', async () => {
        mockApi({ items: [story({ status: 'in_sprint', up_votes: 2, comment_count: 1, request_count: 3 })] });
        const wrapper = await mountList();

        const row = wrapper.find('[data-story]');
        expect(row.element.tagName).toBe('BUTTON');
        expect(row.attributes('aria-expanded')).toBe('false');
        await row.trigger('click');
        expect(wrapper.emitted('select')).toEqual([['01-first']]);
        expect(row.text()).toContain('In sprint');
        expect(row.text()).toContain('01-first');
        expect(row.text()).toContain('▲ 2');
        expect(row.text()).toContain('1 comment');
        expect(row.text()).toContain('3 requests');
    });

    it('folds the open story out under its own row, and closes it on a second click', async () => {
        mockApi({ items: [story(), story({ id: 2, slug: '02-second', title: 'Second story' })] });
        const wrapper = await mountList(undefined, '02-second');

        const rows = wrapper.findAll('[data-story]');
        expect(rows.map((r) => r.attributes('aria-expanded'))).toEqual(['false', 'true']);
        expect(wrapper.findAll('.summary-stub').map((s) => s.text())).toEqual(['02-second']);
        expect(rows[1].element.closest('li').classList.contains('fold--open')).toBe(true);

        await rows[1].trigger('click');
        expect(wrapper.emitted('select')).toEqual([[null]]);
    });

    it('folds the open story closed on a click on its body', async () => {
        mockApi({ items: [story(), story({ id: 2, slug: '02-second', title: 'Second story' })] });
        const wrapper = await mountList(undefined, '02-second');

        await wrapper.find('.summary-stub').trigger('click');
        expect(wrapper.emitted('select')).toEqual([[null]]);
    });

    it('leaves out counts that are zero', async () => {
        mockApi({ items: [story()] });
        const wrapper = await mountList();

        const row = wrapper.find('[data-story]');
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

    it('a + button at the top opens the form; a created story is emitted', async () => {
        mockApi({ items: [story()] });
        const wrapper = await mountList();

        const button = wrapper.find('button[aria-label="New story"]');
        expect(button.text()).toBe('');
        expect(button.find('svg').exists()).toBe(true);
        expect(button.element.closest('ul')).toBeNull();
        expect(button.element.compareDocumentPosition(wrapper.find('ul').element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
        expect(wrapper.text()).not.toContain('Write it here, or start one from a request');
        await button.trigger('click');

        const form = wrapper.findComponent(StoryForm);
        expect(form.exists()).toBe(true);
        form.vm.$emit('created', story({ slug: '02-new' }));
        expect(wrapper.emitted('created')[0][0].slug).toBe('02-new');
    });

    it('has no New story card without can_create', async () => {
        mockApi({ items: [story()], canCreate: false });
        const wrapper = await mountList();

        expect(wrapper.find('button[aria-label="New story"]').exists()).toBe(false);
    });

    it('offers a reset when a filter matches nothing', async () => {
        mockApi({ items: [] });
        const wrapper = await mountList({ status: 'archived', q: '', page: 1 });

        expect(wrapper.text()).toContain('No stories match.');
        await wrapper.findAll('button').find((b) => b.text() === 'Reset filters').trigger('click');
        expect(wrapper.emitted('update:filters')).toEqual([[{ status: 'active', q: '' }]]);
    });
});
