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
        user_story: null,
        can: { update: true },
        ...overrides,
    };
}

// Answer the submissions index (GET) plus the writes the list now drives through
// the store: POST echoes the sent body as a new row; PATCH merges it onto id.
function mockApi({ index = [], canCreate = true } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/submissions')) {
            return { ok: true, status: 200, json: async () => ({ data: index, meta: { can_create: canCreate } }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (method === 'POST') {
            return { ok: true, status: 201, json: async () => ({ data: { id: 99, status: 'new', can: { update: true }, ...body } }) };
        }
        // PATCH
        const id = Number(url.split('/').pop());
        return { ok: true, status: 200, json: async () => ({ data: { ...submission({ id }), ...body } }) };
    });
}

const mountOpts = (props = {}) => ({
    props: { slug: 'kopplr-werkt', ...props },
    global: { stubs: routerLinkStub },
});
const button = (wrapper, text) => wrapper.findAll('button').find((b) => b.text() === text);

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
});
