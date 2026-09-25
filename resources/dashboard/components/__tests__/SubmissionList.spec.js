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
// drives through the store: POST echoes the sent body as a new row; PATCH merges
// it onto the indexed row with that id.
function mockApi({ index = [], canCreate = true, fail = false } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/submissions')) {
            return { ok: true, status: 200, json: async () => ({ data: index, meta: { can_create: canCreate } }) };
        }
        if (method === 'GET' && url.endsWith('/stories')) {
            return { ok: true, status: 200, json: async () => ({ data: projectStories, meta: {} }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (method === 'POST') {
            return { ok: true, status: 201, json: async () => ({ data: { id: 99, status: 'new', can: { update: true }, ...body } }) };
        }
        // PATCH
        if (fail) {
            return { ok: false, status: 422, json: async () => ({ message: 'nope' }) };
        }
        const id = Number(url.split('/').pop());
        const current = index.find((s) => s.id === id) ?? submission({ id });
        return { ok: true, status: 200, json: async () => ({ data: { ...current, ...body } }) };
    });
}

const mountOpts = (props = {}) => ({
    props: { slug: 'kopplr-werkt', ...props },
    global: { stubs: routerLinkStub },
});
const button = (wrapper, text) => wrapper.findAll('button').find((b) => b.text() === text);
const patches = (fetch) => fetch.mock.calls
    .filter(([, opts]) => opts?.method === 'PATCH')
    .map(([url, opts]) => ({ url, body: JSON.parse(opts.body) }));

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

    it('puts the status control in the header for a triager', async () => {
        global.fetch = mockApi({ index: [submission({ can: { update: true, triage: true } })] });
        const wrapper = mount(SubmissionList, mountOpts());
        await flushPromises();

        expect(wrapper.find('.submission-row__head > select[name="status"]').exists()).toBe(true);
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

        it('shows status and story controls only on rows the caller may triage', async () => {
            global.fetch = mockApi({
                index: [triageable({ id: 1 }), submission({ id: 2 })],
            });
            const wrapper = mount(SubmissionList, mountOpts());
            await flushPromises();

            const [mine, theirs] = wrapper.findAll('.row');
            expect(mine.find('select[name="status"]').exists()).toBe(true);
            expect(mine.find('select[name="user_story_id"]').exists()).toBe(true);
            expect(theirs.find('select').exists()).toBe(false);
            expect(theirs.find('.row__status').text()).toContain('new');
        });

        it('does not load the project stories when no row can be triaged', async () => {
            global.fetch = mockApi({ index: [submission()] });
            mount(SubmissionList, mountOpts());
            await flushPromises();

            expect(global.fetch.mock.calls.some(([url]) => url.endsWith('/stories'))).toBe(false);
        });

        it('sets the status through the store, including back to new', async () => {
            global.fetch = mockApi({ index: [triageable({ id: 7, status: 'promoted' })] });
            const wrapper = mount(SubmissionList, mountOpts());
            await flushPromises();

            const select = wrapper.find('select[name="status"]');
            expect(select.element.value).toBe('promoted');
            expect(select.findAll('option').map((o) => o.element.value)).toEqual(['new', 'promoted', 'declined']);

            await select.setValue('new');
            await flushPromises();

            expect(patches(global.fetch)).toEqual([
                { url: '/api/projects/kopplr-werkt/submissions/7', body: { status: 'new' } },
            ]);
            expect(wrapper.find('select[name="status"]').element.value).toBe('new');
        });

        it('links, changes and clears the covering story', async () => {
            global.fetch = mockApi({ index: [triageable({ id: 7 })] });
            const wrapper = mount(SubmissionList, mountOpts());
            await flushPromises();

            const select = () => wrapper.find('select[name="user_story_id"]');
            // "No story" plus every story on the project.
            expect(select().findAll('option').map((o) => o.text())).toEqual(['No story', 'Dark mode', 'Light mode']);
            expect(select().element.value).toBe('');

            await select().setValue('13');
            await flushPromises();
            await select().setValue('');
            await flushPromises();

            expect(patches(global.fetch).map((p) => p.body)).toEqual([
                { user_story_id: 13 },
                { user_story_id: null },
            ]);
        });

        it('says so when a triage change fails', async () => {
            global.fetch = mockApi({ index: [triageable({ id: 7 })], fail: true });
            const wrapper = mount(SubmissionList, mountOpts());
            await flushPromises();

            await wrapper.find('select[name="status"]').setValue('declined');
            await flushPromises();

            expect(wrapper.find('.submission-list__status--error').text()).toContain('Could not save');
            // The control falls back to what is actually saved.
            expect(wrapper.find('select[name="status"]').element.value).toBe('new');
        });
    });
});
