import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SubmissionList from '../SubmissionList.vue';
import SubmissionForm from '../SubmissionForm.vue';

function submission(overrides = {}) {
    return {
        id: 1,
        type: 'bug',
        title: 'Login broken',
        body: 'Details',
        status: 'new',
        can: { update: true },
        ...overrides,
    };
}

// A fetch mock that answers the submissions index; writes are exercised through
// the SubmissionForm child, which is stubbed in most cases.
function mockApi({ index = [], canCreate = true } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/submissions')) {
            return { ok: true, status: 200, json: async () => ({ data: index, meta: { can_create: canCreate } }) };
        }
        throw new Error(`unexpected ${method} ${url}`);
    });
}

const mountOpts = (props = {}) => ({ props: { slug: 'kopplr-werkt', ...props } });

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
        expect(wrapper.findAll('button').some((b) => b.text() === 'New request')).toBe(false);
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

    it('opens the form and prepends a newly created submission', async () => {
        global.fetch = mockApi({ index: [submission({ id: 1, title: 'Existing' })] });
        const wrapper = mount(SubmissionList, mountOpts());
        await flushPromises();

        await wrapper.findAll('button').find((b) => b.text() === 'New request').trigger('click');
        const form = wrapper.findComponent(SubmissionForm);
        expect(form.exists()).toBe(true);

        form.vm.$emit('saved', submission({ id: 2, title: 'Brand new' }));
        await flushPromises();

        expect(wrapper.text()).toContain('Brand new');
        expect(wrapper.findComponent(SubmissionForm).exists()).toBe(false); // closed
    });

    it('replaces an edited submission in place after save', async () => {
        global.fetch = mockApi({ index: [submission({ id: 1, title: 'Before' })] });
        const wrapper = mount(SubmissionList, mountOpts());
        await flushPromises();

        await wrapper.findAll('button').find((b) => b.text() === 'Edit').trigger('click');
        const form = wrapper.findComponent(SubmissionForm);
        expect(form.props('submission')).toMatchObject({ id: 1 });

        form.vm.$emit('saved', submission({ id: 1, title: 'After' }));
        await flushPromises();

        expect(wrapper.text()).toContain('After');
        expect(wrapper.text()).not.toContain('Before');
        expect(wrapper.findAll('.row')).toHaveLength(1);
    });
});
