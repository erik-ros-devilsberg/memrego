import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SubmissionList from '../SubmissionList.vue';
import SubmissionForm from '../SubmissionForm.vue';

const routerLinkStub = {
    'router-link': {
        props: ['to'],
        template: '<a :href="to"><slot /></a>',
    },
};

function submission(overrides = {}) {
    return {
        id: 1,
        type: 'bug',
        title: 'Login broken',
        body: 'Details',
        status: 'new',
        user_story_id: null,
        user_story: null,
        can: { update: true, triage: false },
        ...overrides,
    };
}

const projectStories = [
    { id: 12, slug: '12-dark-mode', title: 'Dark mode', status: 'backlog' },
    { id: 13, slug: '13-light-mode', title: 'Light mode', status: 'backlog' },
];

// Answer the submissions and stories indexes (GET) plus the writes the list
// drives through the store: POST /submissions echoes the sent body as a new row;
// PATCH merges it onto the indexed row with that id; the triage endpoints apply
// the server's status rules to that row.
function mockApi({ index = [], canCreate = true, fail = false } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.split('?')[0].endsWith('/submissions')) {
            return { ok: true, status: 200, json: async () => ({ data: index, meta: { can_create: canCreate } }) };
        }
        if (method === 'GET' && url.endsWith('/stories')) {
            return { ok: true, status: 200, json: async () => ({ data: projectStories, meta: {} }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (method === 'POST' && url.endsWith('/submissions')) {
            return { ok: true, status: 201, json: async () => ({ data: { id: 99, status: 'new', can: { update: true }, ...body } }) };
        }
        if (fail) {
            return { ok: false, status: 422, json: async () => ({ message: 'nope' }) };
        }
        const [, idPart, action] = url.match(/\/submissions\/(\d+)(?:\/(\w+))?$/);
        const current = index.find((s) => s.id === Number(idPart)) ?? submission({ id: Number(idPart) });
        const ok = (data) => ({ ok: true, status: 200, json: async () => ({ data: { ...current, ...data } }) });
        if (action === 'story' && method === 'PUT') {
            const story = projectStories.find((st) => st.id === body.user_story_id);
            return ok({ status: 'promoted', user_story_id: story.id, user_story: { slug: story.slug, title: story.title, status: story.status } });
        }
        if (action === 'story' && method === 'DELETE') return ok({ status: 'new', user_story_id: null, user_story: null });
        if (action === 'decline') return ok({ status: 'declined' });
        if (action === 'reopen') return ok({ status: 'new' });
        return ok(body); // PATCH
    });
}

const mountOpts = (props = {}) => ({
    props: { slug: 'kopplr-werkt', ...props },
    global: { stubs: routerLinkStub },
});
const button = (wrapper, text) => wrapper.findAll('button').find((b) => b.text() === text);
// Every write the list sent, as method + url (+ body when there is one).
const writes = (fetch) => fetch.mock.calls
    .filter(([url, opts]) => opts?.method && opts.method !== 'GET' && !url.includes('csrf'))
    .map(([url, opts]) => (opts.body ? { method: opts.method, url, body: JSON.parse(opts.body) } : { method: opts.method, url }));

describe('SubmissionList.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('lists submissions with their title, type and status', async () => {
        global.fetch = mockApi({ index: [submission({ title: 'Login broken', type: 'bug', status: 'new' })] });
        const wrapper = mount(SubmissionList, mountOpts());
        await flushPromises();

        const row = wrapper.find('.row');
        expect(row.text()).toContain('Login broken');
        expect(row.text()).toContain('bug');
        expect(row.find('.row__status').text()).toContain('new');
    });

    it('leads the header with the status and ends it with the type pill', async () => {
        global.fetch = mockApi({ index: [submission({ status: 'promoted', type: 'bug' })] });
        const wrapper = mount(SubmissionList, mountOpts());
        await flushPromises();

        const head = wrapper.findAll('.submission-row__head > *');
        expect(head[0].classes()).toContain('row__status');
        expect(head[0].text()).toBe('promoted');
        expect(head.at(-1).classes()).toContain('badge');
        expect(head.at(-1).text()).toBe('bug');
    });

    it('shows the status read-only in the header, even for a triager', async () => {
        global.fetch = mockApi({ index: [submission({ can: { update: true, triage: true } })] });
        const wrapper = mount(SubmissionList, mountOpts());
        await flushPromises();

        // The status follows the story, so there is no status control.
        expect(wrapper.find('select[name="status"]').exists()).toBe(false);
        expect(wrapper.find('.submission-row__head > .row__status').text()).toBe('new');
        expect(wrapper.find('.submission-row__head > :last-child').classes()).toContain('badge');
    });

    it('shows the New request button only when can_create is true', async () => {
        global.fetch = mockApi({ index: [submission()], canCreate: false });
        const wrapper = mount(SubmissionList, mountOpts());
        await flushPromises();
        expect(button(wrapper, 'New request')).toBeUndefined();
    });

    it('offers Edit only on rows the caller may update', async () => {
        global.fetch = mockApi({
            index: [
                submission({ id: 1, can: { update: true } }),
                submission({ id: 2, can: { update: false } }),
            ],
        });
        const wrapper = mount(SubmissionList, mountOpts());
        await flushPromises();

        const rows = wrapper.findAll('.row');
        expect(rows[0].findAll('button').some((b) => b.text() === 'Edit')).toBe(true);
        expect(rows[1].findAll('button').some((b) => b.text() === 'Edit')).toBe(false);
    });

    it('links a promoted request to the story that covers it', async () => {
        global.fetch = mockApi({
            index: [submission({
                status: 'promoted',
                user_story: { slug: '12-dark-mode', title: 'Dark mode', status: 'in_sprint' },
            })],
        });
        const wrapper = mount(SubmissionList, mountOpts());
        await flushPromises();

        const link = wrapper.find('.row a');
        expect(link.attributes('href')).toBe('/projects/kopplr-werkt/stories/12-dark-mode');
        expect(link.text()).toContain('Dark mode');
    });

    it('shows no covering story on an unlinked request', async () => {
        global.fetch = mockApi({ index: [submission({ user_story: null })] });
        const wrapper = mount(SubmissionList, mountOpts());
        await flushPromises();

        expect(wrapper.find('.row a').exists()).toBe(false);
    });

    it('creates a request through the store and shows it, newest first', async () => {
        global.fetch = mockApi({ index: [submission({ id: 1, title: 'Existing' })] });
        const wrapper = mount(SubmissionList, mountOpts());
        await flushPromises();

        await button(wrapper, 'New request').trigger('click');
        await wrapper.find('input[name="title"]').setValue('Brand new');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        // The store prepends the new request; the list reflects it and closes.
        expect(wrapper.findAll('.row__title').map((t) => t.text())).toEqual(['Brand new', 'Existing']);
        expect(wrapper.findComponent(SubmissionForm).exists()).toBe(false);
    });

    it('edits a request through the store, replacing it in place', async () => {
        global.fetch = mockApi({ index: [submission({ id: 1, title: 'Before' })] });
        const wrapper = mount(SubmissionList, mountOpts());
        await flushPromises();

        await button(wrapper, 'Edit').trigger('click');
        const form = wrapper.findComponent(SubmissionForm);
        expect(form.props('submission')).toMatchObject({ id: 1 });

        await wrapper.find('input[name="title"]').setValue('After');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(wrapper.findAll('.row__title').map((t) => t.text())).toEqual(['After']);
        expect(wrapper.findAll('.row')).toHaveLength(1);
    });

    describe('triage', () => {
        const triageable = (overrides = {}) => submission({ can: { update: true, triage: true }, ...overrides });
        const base = '/api/projects/kopplr-werkt/submissions/7';

        it('shows the story select and Decline only on rows the caller may triage', async () => {
            global.fetch = mockApi({ index: [triageable({ id: 1 }), submission({ id: 2 })] });
            const wrapper = mount(SubmissionList, mountOpts());
            await flushPromises();

            const [mine, theirs] = wrapper.findAll('.row');
            expect(mine.find('select[name="user_story_id"]').exists()).toBe(true);
            expect(mine.findAll('button').some((b) => b.text() === 'Decline')).toBe(true);
            expect(theirs.find('select').exists()).toBe(false);
            expect(theirs.findAll('button').some((b) => ['Decline', 'Reopen'].includes(b.text()))).toBe(false);
        });

        it('does not load the project stories when no row can be triaged', async () => {
            global.fetch = mockApi({ index: [submission()] });
            mount(SubmissionList, mountOpts());
            await flushPromises();

            expect(global.fetch.mock.calls.some(([url]) => url.endsWith('/stories'))).toBe(false);
        });

        it('attaching a story promotes the request; detaching returns it to new', async () => {
            global.fetch = mockApi({ index: [triageable({ id: 7 })] });
            const wrapper = mount(SubmissionList, mountOpts());
            await flushPromises();

            const select = () => wrapper.find('select[name="user_story_id"]');
            expect(select().findAll('option').map((o) => o.text())).toEqual(['No story', 'Dark mode', 'Light mode']);

            await select().setValue('13');
            await flushPromises();
            expect(wrapper.find('.row__status').text()).toBe('promoted');
            // A request with a story can be neither declined nor reopened.
            expect(button(wrapper, 'Decline')).toBeUndefined();

            await select().setValue('');
            await flushPromises();
            expect(wrapper.find('.row__status').text()).toBe('new');

            expect(writes(global.fetch)).toEqual([
                { method: 'PUT', url: `${base}/story`, body: { user_story_id: 13 } },
                { method: 'DELETE', url: `${base}/story` },
            ]);
        });

        it('shows a shipped request as done, with its story and no decline or reopen', async () => {
            global.fetch = mockApi({
                index: [triageable({
                    id: 7,
                    status: 'done',
                    user_story_id: 12,
                    user_story: { slug: '12-dark-mode', title: 'Dark mode', status: 'done' },
                })],
            });
            const wrapper = mount(SubmissionList, mountOpts());
            await flushPromises();

            expect(wrapper.find('.row__status').text()).toBe('done');
            expect(wrapper.find('select[name="user_story_id"]').element.value).toBe('12');
            expect(button(wrapper, 'Decline')).toBeUndefined();
            expect(button(wrapper, 'Reopen')).toBeUndefined();
        });

        it('declines a request without a story, and reopens it', async () => {
            global.fetch = mockApi({ index: [triageable({ id: 7 })] });
            const wrapper = mount(SubmissionList, mountOpts());
            await flushPromises();

            await button(wrapper, 'Decline').trigger('click');
            await flushPromises();
            expect(wrapper.find('.row__status').text()).toBe('declined');

            await button(wrapper, 'Reopen').trigger('click');
            await flushPromises();
            expect(wrapper.find('.row__status').text()).toBe('new');

            expect(writes(global.fetch)).toEqual([
                { method: 'POST', url: `${base}/decline` },
                { method: 'POST', url: `${base}/reopen` },
            ]);
        });

        it('says so when a triage change fails, and resets the story select', async () => {
            global.fetch = mockApi({ index: [triageable({ id: 7 })], fail: true });
            const wrapper = mount(SubmissionList, mountOpts());
            await flushPromises();

            await wrapper.find('select[name="user_story_id"]').setValue('12');
            await flushPromises();

            expect(wrapper.find('.submission-list__status--error').text()).toContain('Could not save');
            expect(wrapper.find('select[name="user_story_id"]').element.value).toBe('');
        });
    });

    describe('filters', () => {
        const withFilters = (filters = {}) => mountOpts({ filters });
        const lastGet = () => global.fetch.mock.calls.filter(([url]) => url.includes('/submissions')).at(-1)[0];

        it('shows no filter controls without a filters prop (the project board)', async () => {
            global.fetch = mockApi({ index: [submission()] });
            const wrapper = mount(SubmissionList, mountOpts());
            await flushPromises();

            expect(wrapper.find('.submission-filters').exists()).toBe(false);
        });

        it('loads with the given filters and reflects them in the controls', async () => {
            global.fetch = mockApi({ index: [submission()] });
            const wrapper = mount(SubmissionList, withFilters({ status: 'done', type: 'bug', q: 'login' }));
            await flushPromises();

            expect(lastGet()).toBe('/api/projects/kopplr-werkt/submissions?status=done&type=bug&q=login');
            expect(wrapper.find('select[name="filter-status"]').element.value).toBe('done');
            expect(wrapper.find('select[name="filter-status"]').findAll('option').map((o) => o.element.value))
                .toEqual(['', 'new', 'promoted', 'done', 'declined']);
            expect(wrapper.find('select[name="filter-type"]').element.value).toBe('bug');
            expect(wrapper.find('input[name="filter-q"]').element.value).toBe('login');
        });

        it('emits the new filters when a select changes', async () => {
            global.fetch = mockApi({ index: [submission()] });
            const wrapper = mount(SubmissionList, withFilters({ q: 'login' }));
            await flushPromises();

            await wrapper.find('select[name="filter-type"]').setValue('feature');

            expect(wrapper.emitted('update:filters').at(-1)[0]).toEqual({ status: '', type: 'feature', q: 'login' });
        });

        it('emits the search 300 ms after typing stops', async () => {
            vi.useFakeTimers();
            try {
                global.fetch = mockApi({ index: [submission()] });
                const wrapper = mount(SubmissionList, withFilters({}));
                await flushPromises();

                await wrapper.find('input[name="filter-q"]').setValue('lo');
                await wrapper.find('input[name="filter-q"]').setValue('login');
                vi.advanceTimersByTime(299);
                expect(wrapper.emitted('update:filters')).toBeUndefined();

                vi.advanceTimersByTime(1);
                expect(wrapper.emitted('update:filters')).toEqual([[{ status: '', type: '', q: 'login' }]]);
            } finally {
                vi.useRealTimers();
            }
        });

        it('reloads when the filters prop changes', async () => {
            global.fetch = mockApi({ index: [submission()] });
            const wrapper = mount(SubmissionList, withFilters({}));
            await flushPromises();

            await wrapper.setProps({ filters: { status: 'declined' } });
            await flushPromises();

            expect(lastGet()).toBe('/api/projects/kopplr-werkt/submissions?status=declined');
        });

        it('says no requests match and offers to clear the filters', async () => {
            global.fetch = mockApi({ index: [] });
            const wrapper = mount(SubmissionList, withFilters({ status: 'declined' }));
            await flushPromises();

            expect(wrapper.text()).toContain('No requests match');
            expect(wrapper.text()).not.toContain('No requests yet');

            await button(wrapper, 'Clear filters').trigger('click');
            expect(wrapper.emitted('update:filters').at(-1)[0]).toEqual({ status: '', type: '', q: '' });
        });
    });
});
