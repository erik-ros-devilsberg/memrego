import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SubmissionList from '../SubmissionList.vue';
import { useLiveEventsStore } from '../../../../modules/live/stores/liveEvents.js';
import { useSubmissionsStore } from '../../stores/submissions.js';
import SubmissionForm from '../SubmissionForm.vue';


// Listed newest first: a lower id is filed a minute later, so fixtures read in the order shown.
function submission(overrides = {}) {
    const id = overrides.id ?? 1;
    return {
        id: 1,
        type: 'bug',
        title: 'Login broken',
        body: 'Details',
        status: 'new',
        user_story_id: null,
        user_story: null,
        created_at: new Date(Date.now() - id * 60 * 1000).toISOString(),
        can: { update: true, triage: false, vote: true },
        ...overrides,
    };
}

// Answer the submissions index (with optional paging meta) and echo a created
// request. Every index URL is recorded so a test can check the query sent.
function mockApi({ index = [], canCreate = true, paging = null } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.split('?')[0].endsWith('/submissions')) {
            const meta = { can_create: canCreate, ...(paging ?? {}) };
            return { ok: true, status: 200, json: async () => ({ data: index, meta }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        const body = opts.body ? JSON.parse(opts.body) : null;
        return { ok: true, status: 201, json: async () => ({ data: { id: 99, status: 'new', can: { update: true }, ...body } }) };
    });
}

const PAGE_FILTERS = { status: 'active', type: '', q: '', page: 1 };

// The open request's body is SubmissionDetail; a stub shows which one is open.
const detailStub = {
    SubmissionDetail: { props: ['slug', 'submission'], template: '<div class="detail-stub">{{ submission.id }}</div>' },
};

const mountOpts = (props = {}) => ({
    props: { slug: 'kopplr-werkt', ...props },
    global: { stubs: detailStub },
});
// The project layout loads the requests into the store; the list only reads them.
// `openId` is the open request, as the requests page sets it from the URL.
function mountList(opts, openId = null) {
    const store = useSubmissionsStore();
    store.load('kopplr-werkt');
    store.open(openId);
    return mount(SubmissionList, opts);
}
const indexUrls = (fetch) => fetch.mock.calls
    .map(([url, opts]) => [url, opts?.method ?? 'GET'])
    .filter(([url, method]) => method === 'GET' && url.split('?')[0].endsWith('/submissions'))
    .map(([url]) => url);
const rows = (wrapper) => wrapper.findAll('[data-request]');
const byLabel = (wrapper, label) => wrapper.find(`[aria-label="${label}"]`);

describe('SubmissionList.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => {
        vi.restoreAllMocks();
        vi.useRealTimers();
    });

    it('shows each request with its title first, one status pill (a bug by its outline), and story and age', async () => {
        global.fetch = mockApi({
            index: [
                submission({ id: 1, title: 'Login broken', status: 'new', type: 'bug' }),
                submission({
                    id: 2,
                    title: 'Dark mode',
                    status: 'promoted',
                    type: 'feature',
                    user_story: { slug: '12-dark-mode', title: 'Dark Mode', status: 'backlog' },
                }),
            ],
        });
        const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }));
        await flushPromises();

        const [first, second] = rows(wrapper);
        const pill = (i) => wrapper.findAll('li .row')[i].find('.row__end .badge');
        expect(first.find('.row__title').text()).toBe('Login broken');
        expect(first.find('.row__meta .row__slug').text()).toBe('#1');
        expect(second.find('.row__meta .row__slug').text()).toBe('#2');
        expect(pill(0).text()).toBe('New');
        expect(pill(0).classes()).toContain('badge--bug');
        expect(first.text()).toContain('today');
        expect(pill(1).text()).toBe('Promoted');
        expect(second.text()).toContain('Dark Mode');
    });

    it('puts the pill above the votes, beside the row\'s button (the pill on the title\'s line, the votes on the second)', async () => {
        global.fetch = mockApi({ index: [submission({ id: 1, title: 'Login broken' })] });
        const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }));
        await flushPromises();

        const row = wrapper.get('li .row');
        expect(row.find('.row__open .badge').exists()).toBe(false);
        const end = row.get('.row__open + .row__end');
        expect(end.findAll(':scope > *').map((el) => el.classes()[0])).toEqual(['badge', 'vote-control']);
    });

    it('shows the comments on each row, and nothing when there are none', async () => {
        global.fetch = mockApi({
            index: [
                submission({ id: 1, title: 'Login broken', up_votes: 4, comment_count: 1 }),
                submission({ id: 2, title: 'Quiet one', up_votes: 0, comment_count: 0 }),
            ],
        });
        const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }));
        await flushPromises();

        const [first, second] = rows(wrapper);
        expect(first.find('.row__meta').text()).toContain('1 comment');
        expect(second.find('.row__meta').text()).not.toContain('comment');
    });

    it('votes from a closed row, and the row stays closed', async () => {
        global.fetch = mockApi({ index: [submission({ id: 1, status: 'new', up_votes: 4 })] });
        const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }));
        await flushPromises();
        const vote = vi.spyOn(useSubmissionsStore(), 'vote').mockResolvedValue(submission());

        const row = wrapper.get('li .row');
        expect(row.find('.vote-control__count').text()).toBe('4');
        await row.get('button[aria-label="Vote up"]').trigger('click');
        await flushPromises();

        expect(vote).toHaveBeenCalledWith(1, 'up');
        expect(rows(wrapper)[0].attributes('aria-expanded')).toBe('false');
        // The control sits beside the row's button: buttons cannot nest.
        expect(rows(wrapper)[0].find('.vote-control').exists()).toBe(false);
    });

    it('folds the open request out under its own row and marks it open', async () => {
        global.fetch = mockApi({ index: [submission({ id: 1 }), submission({ id: 2 })] });
        const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }), 2);
        await flushPromises();

        expect(rows(wrapper).map((r) => r.attributes('aria-expanded'))).toEqual(['false', 'true']);
        expect(wrapper.findAll('.detail-stub').map((d) => d.text())).toEqual(['2']);
        const openItem = rows(wrapper)[1].element.closest('li');
        expect(openItem.classList.contains('fold--open')).toBe(true);
        expect(openItem.querySelector('.detail-stub')).not.toBeNull();
    });

    it('drops the date from the open request header; the open request shows it', async () => {
        global.fetch = mockApi({ index: [submission({ id: 1 }), submission({ id: 2 })] });
        const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }), 2);
        await flushPromises();

        const [closed, open] = rows(wrapper);
        expect(closed.text()).toContain('today');
        expect(open.text()).not.toContain('today');
    });

    it('opens a request on click, and folds the open one closed on a second click', async () => {
        global.fetch = mockApi({ index: [submission({ id: 1 }), submission({ id: 2 })] });
        const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }), 2);
        await flushPromises();

        await rows(wrapper)[0].trigger('click');
        await rows(wrapper)[1].trigger('click');
        expect(wrapper.emitted('select')).toEqual([[1], [null]]);
    });

    it('folds the open request closed on a click on its body', async () => {
        global.fetch = mockApi({ index: [submission({ id: 1 }), submission({ id: 2 })] });
        const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }), 2);
        await flushPromises();

        await wrapper.find('.detail-stub').trigger('click');
        expect(wrapper.emitted('select')).toEqual([[null]]);
    });

    it('drops an open request from the list once a change takes it out of the filter', async () => {
        global.fetch = mockApi({ index: [submission({ id: 1 }), submission({ id: 2, title: 'Dark mode' })] });
        const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }), 2);
        await flushPromises();
        expect(rows(wrapper)).toHaveLength(2);

        useSubmissionsStore().apply(submission({ id: 2, title: 'Dark mode', status: 'declined', updated_at: '2030-01-01T00:00:00.000000Z' }));
        await flushPromises();

        expect(rows(wrapper).map((r) => r.text())).toEqual([expect.stringContaining('Login broken')]);
    });

    describe('filters', () => {
        it('loads all of the project\'s requests once, whatever the filters, and never again for a filter', async () => {
            global.fetch = mockApi();
            const wrapper = mountList(mountOpts({ filters: { status: 'active', type: 'bug', q: 'login', page: 2 } }));
            await flushPromises();
            await wrapper.setProps({ filters: { ...PAGE_FILTERS, type: 'feature', page: 1 } });
            await flushPromises();

            expect(indexUrls(global.fetch)).toEqual(['/api/projects/kopplr-werkt/submissions']);
        });

        it('filters by status, type and search text in the browser', async () => {
            global.fetch = mockApi({ index: [
                submission({ id: 1, title: 'Login broken', status: 'new', type: 'bug' }),
                submission({ id: 2, title: 'Login slow', status: 'promoted', type: 'feature' }),
                submission({ id: 3, title: 'Login gone', status: 'declined', type: 'bug' }),
                submission({ id: 4, title: 'Dark mode', status: 'new', type: 'bug', body: 'login screen too' }),
            ] });
            const wrapper = mountList(mountOpts({ filters: { status: 'active', type: 'bug', q: 'login', page: 1 } }));
            await flushPromises();

            expect(rows(wrapper).map((r) => r.find('.row__title').text())).toEqual(['Login broken', 'Dark mode']);
            await wrapper.setProps({ filters: { status: 'all', type: '', q: 'gone', page: 1 } });
            expect(rows(wrapper).map((r) => r.find('.row__title').text())).toEqual(['Login gone']);
        });

        it('offers Active first and All statuses last, and emits a status change', async () => {
            global.fetch = mockApi();
            const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }));
            await flushPromises();

            const select = byLabel(wrapper, 'Filter by status');
            const options = select.findAll('option').map((o) => [o.attributes('value'), o.text()]);
            expect(options[0]).toEqual(['active', 'Active']);
            expect(options.at(-1)).toEqual(['all', 'All statuses']);
            expect(select.element.value).toBe('active');

            await select.setValue('declined');
            expect(wrapper.emitted('update:filters').at(-1)[0]).toEqual({ status: 'declined', type: '', q: '' });
        });

        it('searches 300 ms after typing stops, or at once with the search button', async () => {
            vi.useFakeTimers();
            global.fetch = mockApi();
            const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }));
            await flushPromises();

            await byLabel(wrapper, 'Search requests').setValue('dark');
            expect(wrapper.emitted('update:filters')).toBeUndefined();
            vi.advanceTimersByTime(300);
            expect(wrapper.emitted('update:filters').at(-1)[0]).toEqual({ status: 'active', type: '', q: 'dark' });

            await byLabel(wrapper, 'Search requests').setValue('light');
            await byLabel(wrapper, 'Search').trigger('click');
            expect(wrapper.emitted('update:filters').at(-1)[0]).toEqual({ status: 'active', type: '', q: 'light' });
        });

        it('says no requests match and offers to reset the filters', async () => {
            global.fetch = mockApi({ index: [submission({ title: 'Login broken' })] });
            const wrapper = mountList(mountOpts({ filters: { ...PAGE_FILTERS, q: 'zzz' } }));
            await flushPromises();

            expect(wrapper.text()).toContain('No requests match');
            await wrapper.findAll('button').find((b) => b.text() === 'Reset filters').trigger('click');
            expect(wrapper.emitted('update:filters').at(-1)[0]).toEqual({ status: 'active', type: '', q: '' });
        });
    });

    describe('paging', () => {
        const many = () => Array.from({ length: 23 }, (_, n) => submission({ id: n + 1, title: `Request ${n + 1}`, status: 'new' }));

        it('pages in the browser: ten a page, the range and total, no Previous on the first page', async () => {
            global.fetch = mockApi({ index: many() });
            const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }));
            await flushPromises();

            expect(rows(wrapper)).toHaveLength(10);
            expect(wrapper.text()).toContain('1–10 of 23');
            expect(byLabel(wrapper, 'Previous page').exists()).toBe(false);
            await byLabel(wrapper, 'Next page').trigger('click');
            expect(wrapper.emitted('update:page')).toEqual([[2]]);
        });

        it('shows the last page and hides Next there', async () => {
            global.fetch = mockApi({ index: many() });
            const wrapper = mountList(mountOpts({ filters: { ...PAGE_FILTERS, page: 3 } }));
            await flushPromises();

            expect(rows(wrapper).map((r) => r.find('.row__title').text())).toEqual(['Request 21', 'Request 22', 'Request 23']);
            expect(wrapper.text()).toContain('21–23 of 23');
            expect(byLabel(wrapper, 'Next page').exists()).toBe(false);
        });
    });

    describe('new request', () => {
        it('puts a + button at the top that opens the form', async () => {
            global.fetch = mockApi({ index: [submission()] });
            const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }));
            await flushPromises();

            const button = wrapper.find('button[aria-label="New request"]');
            expect(button.exists()).toBe(true);
            // At the top, above the list, and only a + (no label, no title and description card).
            expect(button.text()).toBe('');
            expect(button.find('svg').exists()).toBe(true);
            expect(button.element.closest('ul')).toBeNull();
            expect(button.element.compareDocumentPosition(wrapper.find('ul').element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
            expect(wrapper.text()).not.toContain('A bug or a feature you want');

            await button.trigger('click');
            expect(wrapper.findComponent(SubmissionForm).exists()).toBe(true);
        });

        it('has no New request card for someone who may not file one', async () => {
            global.fetch = mockApi({ index: [submission()], canCreate: false });
            const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }));
            await flushPromises();

            expect(wrapper.find('button[aria-label="New request"]').exists()).toBe(false);
        });

        it('selects the request it just filed', async () => {
            global.fetch = mockApi({ index: [] });
            const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }));
            await flushPromises();

            await wrapper.find('button[aria-label="New request"]').trigger('click');
            wrapper.findComponent(SubmissionForm).vm.$emit('saved', { id: 99 });
            await flushPromises();

            expect(wrapper.emitted('select')).toEqual([[99]]);
        });
    });
});

describe('SubmissionList.vue live updates', () => {
    afterEach(() => vi.restoreAllMocks());

    // The project layout reloads the requests when a change is pushed (live.js);
    // the list follows the store and keeps the open request open.
    it('shows reloaded requests and keeps the open request open', async () => {
        global.fetch = mockApi({ index: [submission()] });
        const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }), 1);
        await flushPromises();
        global.fetch = mockApi({ index: [submission({ title: 'Login broken on Safari' })] });

        await useSubmissionsStore().load('kopplr-werkt', { silent: true });
        await flushPromises();

        expect(wrapper.text()).toContain('Login broken on Safari');
        expect(wrapper.find('.detail-stub').text()).toBe('1');
    });
});

describe('SubmissionList.vue bulk delete', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    function mockWith(canDelete, posts = []) {
        return vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (method === 'GET') {
                return { ok: true, status: 200, json: async () => ({ data: [submission({ id: 1, title: 'One' }), submission({ id: 2, title: 'Two' }), submission({ id: 3, title: 'Three' })], meta: { can_create: true, can_delete: canDelete } }) };
            }
            if (url.includes('csrf')) return { ok: true, status: 204, json: async () => null };
            posts.push({ url, body: JSON.parse(opts.body) });
            return { ok: true, status: 204, json: async () => null };
        });
    }

    it('lets a product owner select requests and delete them after confirming', async () => {
        const posts = [];
        global.fetch = mockWith(true, posts);
        const wrapper = mountList({ ...mountOpts({ filters: PAGE_FILTERS }), attachTo: document.body });
        await flushPromises();

        await byLabel(wrapper, 'Select requests to delete').trigger('click');
        const boxes = wrapper.findAll('input[type="checkbox"]');
        await boxes[0].setValue(true);
        await boxes[2].setValue(true);
        await wrapper.findAll('button').find((b) => b.text() === 'Delete 2').trigger('click');
        expect(posts).toEqual([]);
        await wrapper.get('[role="alertdialog"]').findAll('button').find((b) => b.text() === 'Delete').trigger('click');
        await flushPromises();

        expect(posts).toEqual([{ url: '/api/projects/kopplr-werkt/submissions/delete', body: { ids: [1, 3] } }]);
        expect(rows(wrapper).map((r) => r.find('.row__title').text())).toEqual(['Two']);
    });

    it('offers no bulk delete to someone who may not', async () => {
        global.fetch = mockWith(false);
        const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }));
        await flushPromises();

        expect(byLabel(wrapper, 'Select requests to delete').exists()).toBe(false);
    });
});

describe('SubmissionList.vue changed rows', () => {
    afterEach(() => vi.restoreAllMocks());

    it('tints a request that changed until its row is clicked', async () => {
        global.fetch = mockApi({ index: [submission()] });
        const wrapper = mountList(mountOpts({ filters: PAGE_FILTERS }));
        await flushPromises();

        useLiveEventsStore().receive({ project: 'kopplr-werkt', messages: ['x'], changes: [{ type: 'request', id: 1, deleted: false }] });
        await flushPromises();
        expect(wrapper.get('li .row').classes()).toContain('row--changed');

        await rows(wrapper)[0].trigger('click');
        expect(wrapper.get('li .row').classes()).not.toContain('row--changed');
    });
});
