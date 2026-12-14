import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import StoryList from '../StoryList.vue';
import { useLiveEventsStore } from '../../../../modules/live/stores/liveEvents.js';
import StoryForm from '../StoryForm.vue';
import { useSubmissionsStore } from '../../../requests/stores/submissions.js';
import { useStoriesStore } from '../../stores/stories.js';

function story(overrides = {}) {
    return {
        id: 1,
        slug: '01-first',
        title: 'First story',
        status: 'backlog',
        comment_count: 0,
        can: { update: true, delete: true },
        ...overrides,
    };
}

// Answers the stories index with all the project's stories; records every URL asked for.
function mockApi({ items = [], canCreate = true } = {}) {
    const urls = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        urls.push(url);
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        if ((opts.method ?? 'GET') === 'POST') {
            const body = JSON.parse(opts.body);
            return { ok: true, status: 201, json: async () => ({ data: story({ id: 99, ...body }), requests: [] }) };
        }
        return { ok: true, status: 200, json: async () => ({ data: items, meta: { can_create: canCreate } }) };
    });
    return urls;
}

// The project's stories are loaded when the project is selected (ProjectDetail);
// the list only reads them.
async function mountList(filters = { status: 'active', q: '', page: 1 }) {
    await useStoriesStore().load('kw');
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

    it('reads the stories store: mounting, filters, search and paging never ask the server', async () => {
        const urls = mockApi({ items: [story()] });
        const wrapper = await mountList();

        await wrapper.setProps({ filters: { status: 'shaping', q: 'board', page: 2 } });
        await flushPromises();

        expect(urls).toEqual(['/api/projects/kw/stories']);
    });

    it('counts a ready story as active, and filters to it', async () => {
        mockApi({ items:  [
            story({ id: 1, slug: '01-r', title: 'Ready one', status: 'ready' }),
        ] });
        const titles = (wrapper) => wrapper.findAll('[data-story] .row__title').map((t) => t.text());

        expect(titles(await mountList({ status: 'active', q: '', page: 1 }))).toEqual(['Ready one']);
        const wrapper = await mountList({ status: 'ready', q: '', page: 1 });
        expect(titles(wrapper)).toEqual(['Ready one']);
        expect(wrapper.get('[data-story]').text()).toContain('Ready for implementation');
        expect(wrapper.get('select[aria-label="Filter by status"]').findAll('option').map((o) => o.element.value)).toContain('ready');
    });

    it('filters by status: Active is backlog, shaping and in sprint; All shows every story', async () => {
        mockApi({ items: [
            story({ id: 1, slug: '01-b', title: 'Backlog one', status: 'backlog' }),
            story({ id: 2, slug: '02-s', title: 'Shaping one', status: 'shaping' }),
            story({ id: 3, slug: '03-i', title: 'Sprint one', status: 'in_sprint' }),
            story({ id: 4, slug: '04-d', title: 'Done one', status: 'done' }),
            story({ id: 5, slug: '05-a', title: 'Archived one', status: 'archived' }),
        ] });
        const titles = (wrapper) => wrapper.findAll('[data-story] .row__title').map((t) => t.text());

        expect(titles(await mountList({ status: 'active', q: '', page: 1 }))).toEqual(['Backlog one', 'Shaping one', 'Sprint one']);
        expect(titles(await mountList({ status: 'done', q: '', page: 1 }))).toEqual(['Done one']);
        expect(titles(await mountList({ status: 'all', q: '', page: 1 }))).toHaveLength(5);
    });

    it('searches the title, slug and description', async () => {
        mockApi({ items: [
            story({ id: 1, slug: '01-board', title: 'One' }),
            story({ id: 2, slug: '02-x', title: 'Two', description: 'On the board' }),
            story({ id: 3, slug: '03-y', title: 'Board three' }),
            story({ id: 4, slug: '04-z', title: 'Four' }),
        ] });
        const wrapper = await mountList({ status: 'active', q: 'board', page: 1 });

        expect(wrapper.findAll('[data-story] .row__title').map((t) => t.text())).toEqual(['One', 'Two', 'Board three']);
    });

    it('makes each story row a link to its story page, showing the title, pill and meta', async () => {
        mockApi({ items: [story({ status: 'in_sprint', comment_count: 1 })] });
        const requests = useSubmissionsStore();
        [1, 2, 3].forEach((id) => requests.apply({ id, user_story_id: 1, status: 'promoted' }));
        requests.apply({ id: 4, user_story_id: 2, status: 'promoted' });
        const wrapper = await mountList();

        const row = wrapper.find('[data-story]');
        expect(row.element.tagName).toBe('A');
        expect(wrapper.findComponent(RouterLinkStub).props('to')).toBe('/projects/kw/stories/01-first');
        expect(row.attributes('aria-expanded')).toBeUndefined();
        expect(row.text()).toContain('In sprint');
        // The slug leads the meta line under the title, as on a sprint card.
        expect(row.find('.row__meta .row__slug').text()).toBe('01-first');
        expect(row.find('.row__meta').text()).toMatch(/01-first · /);
        // The status leads the meta line too: on a phone the pill drops and this word shows (mobile.css).
        expect(row.find('.row__meta .row__status:first-child').text()).toBe('In sprint');
        expect(row.text()).not.toContain('▲');
        expect(row.text()).toContain('1 comment');
        expect(row.text()).toContain('3 requests');

        // A request linked elsewhere counts at once, from the store.
        requests.apply({ id: 5, user_story_id: 1, status: 'promoted' });
        await flushPromises();
        expect(row.text()).toContain('4 requests');
    });

    it('folds nothing out', async () => {
        mockApi({ items: [story(), story({ id: 2, slug: '02-second', title: 'Second story' })] });
        const wrapper = await mountList();

        expect(wrapper.find('.fold__body').exists()).toBe(false);
        expect(wrapper.find('.fold--open').exists()).toBe(false);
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
        expect(options).toEqual(['Active', 'Backlog', 'Shaping', 'Ready for implementation', 'In sprint', 'Done', 'Archived', 'All statuses']);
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
        mockApi({ items: Array.from({ length: 12 }, (_, i) => story({ id: i + 1, slug: `s${i + 1}`, title: `Story ${i + 1}` })) });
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
        expect(useStoriesStore().dialog).toBe('new');
        form.vm.$emit('created', story({ slug: '02-new' }));
        expect(wrapper.emitted('created')[0][0].slug).toBe('02-new');
    });

    it('has no New story card without can_create', async () => {
        mockApi({ items: [story()], canCreate: false });
        const wrapper = await mountList();

        expect(wrapper.find('button[aria-label="New story"]').exists()).toBe(false);
    });

    it('offers a reset when a filter matches nothing', async () => {
        mockApi({ items: [story()] });
        const wrapper = await mountList({ status: 'archived', q: '', page: 1 });

        expect(wrapper.text()).toContain('No stories match.');
        await wrapper.findAll('button').find((b) => b.text() === 'Reset filters').trigger('click');
        expect(wrapper.emitted('update:filters')).toEqual([[{ status: 'active', q: '' }]]);
    });
});

describe('StoryList.vue changed rows', () => {
    afterEach(() => vi.restoreAllMocks());

    it('tints a story that changed until its row is clicked', async () => {
        mockApi({ items: [story()] });
        const wrapper = await mountList();

        useLiveEventsStore().receive({ project: 'kw', messages: ['x'], changes: [{ type: 'story', id: 1, slug: '01-first', deleted: false }] });
        await flushPromises();
        expect(wrapper.get('[data-story]').classes()).toContain('row--changed');

        await wrapper.get('[data-story]').trigger('click');
        expect(wrapper.get('[data-story]').classes()).not.toContain('row--changed');
    });

    it('opening a story hands the story page the filtered list, every page of it, to go on to the next', async () => {
        mockApi({ items: [
            story({ id: 1, slug: '01-a', title: 'Board a' }),
            story({ id: 2, slug: '02-b', title: 'Other' }),
            story({ id: 3, slug: '03-c', title: 'Board c', status: 'done' }),
            story({ id: 4, slug: '04-d', title: 'Board d', status: 'shaping' }),
        ] });
        const wrapper = await mountList({ status: 'active', q: 'board', page: 1 });

        await wrapper.findAll('[data-story]')[1].trigger('click');

        expect(useStoriesStore().trail).toEqual({ project: 'kw', slugs: ['01-a', '04-d'], at: '04-d' });
    });
});
