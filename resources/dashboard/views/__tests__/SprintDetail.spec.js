import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SprintDetail from '../SprintDetail.vue';

const routerLinkStub = {
    'router-link': {
        props: ['to'],
        template: '<a :href="to"><slot /></a>',
    },
};

function sprint(overrides = {}) {
    return {
        id: 1,
        slug: '01-first-sprint',
        name: 'First sprint',
        goal: 'Ship the thing',
        risks: 'Time',
        status: 'proposed',
        acceptance_criteria: [
            { text: 'Criterion one', done: false },
            { text: 'Criterion two', done: true },
        ],
        tasks: [{ text: 'Task one', done: false }],
        stories: [
            { id: 9, slug: '03-login', title: 'Login flow', status: 'in_sprint' },
        ],
        ...overrides,
    };
}

// Answer the show GET, and route the PATCH variants (base/approve/cancel) through handlers.
function mockApi({ show, onPatch, onApprove, onCancel } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET') {
            return { ok: true, status: 200, json: async () => ({ data: show }) };
        }
        if (method === 'PATCH' && url.endsWith('/approve')) return onApprove(url);
        if (method === 'PATCH' && url.endsWith('/cancel')) return onCancel(url);
        if (method === 'PATCH') return onPatch(url, JSON.parse(opts.body));
        throw new Error(`unexpected ${method} ${url}`);
    });
}

const mountOpts = (props = {}) => ({
    props: { slug: 'kopplr-werkt', sprintSlug: '01-first-sprint', ...props },
    global: { stubs: routerLinkStub },
});

describe('SprintDetail.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('populates fields and checklist editors from the loaded sprint', async () => {
        global.fetch = mockApi({ show: sprint() });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        expect(wrapper.find('input[name="name"]').element.value).toBe('First sprint');
        expect(wrapper.find('textarea[name="goal"]').element.value).toBe('Ship the thing');
        // two acceptance criteria + one task
        expect(wrapper.findAll('.checklist--criteria .checklist__item')).toHaveLength(2);
        expect(wrapper.findAll('.checklist--tasks .checklist__item')).toHaveLength(1);
    });

    it('links each story through to its edit view', async () => {
        global.fetch = mockApi({ show: sprint() });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        const link = wrapper.find('.sprint-detail__story');
        expect(link.attributes('href')).toBe('/projects/kopplr-werkt/stories/03-login');
        expect(link.text()).toContain('Login flow');
    });

    it('adds, edits, removes checklist items and saves them via PATCH', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 200, json: async () => ({ data: sprint(body) }),
        }));
        global.fetch = mockApi({ show: sprint(), onPatch });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        // edit first criterion text
        await wrapper.find('.checklist--criteria .checklist__item .checklist__text').setValue('Edited one');
        // remove the second criterion
        await wrapper.findAll('.checklist--criteria .checklist__remove')[1].trigger('click');
        // add a task
        await wrapper.find('.checklist--tasks .checklist__add').trigger('click');

        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        const body = onPatch.mock.calls[0][1];
        expect(body.acceptance_criteria).toHaveLength(1);
        expect(body.acceptance_criteria[0]).toMatchObject({ text: 'Edited one' });
        expect(body.tasks).toHaveLength(2);
        expect(wrapper.find('.sprint-detail__saved').exists()).toBe(true);
    });

    it('shows inline validation errors on a 422', async () => {
        const onPatch = vi.fn(async () => ({
            ok: false, status: 422,
            json: async () => ({ message: 'bad', errors: { name: ['The name field is required.'] } }),
        }));
        global.fetch = mockApi({ show: sprint(), onPatch });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(wrapper.find('.sprint-detail__error').text()).toContain('required');
    });

    it('approves via PATCH and reflects the new status without reload', async () => {
        const onApprove = vi.fn(async () => ({
            ok: true, status: 200, json: async () => ({ data: sprint({ status: 'approved' }) }),
        }));
        global.fetch = mockApi({ show: sprint({ status: 'proposed' }), onApprove });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        expect(wrapper.find('.sprint-detail__approve').exists()).toBe(true);
        await wrapper.find('.sprint-detail__approve').trigger('click');
        await flushPromises();

        expect(onApprove).toHaveBeenCalledOnce();
        // approved sprints no longer offer Approve
        expect(wrapper.find('.sprint-detail__approve').exists()).toBe(false);
    });

    it('cancels only after confirmation', async () => {
        const onCancel = vi.fn(async () => ({
            ok: true, status: 200, json: async () => ({ data: sprint({ status: 'cancelled' }) }),
        }));
        global.fetch = mockApi({ show: sprint({ status: 'proposed' }), onCancel });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await wrapper.find('.sprint-detail__cancel').trigger('click');
        expect(onCancel).not.toHaveBeenCalled();

        await wrapper.find('.sprint-detail__confirm-cancel').trigger('click');
        await flushPromises();

        expect(onCancel).toHaveBeenCalledOnce();
        // a cancelled sprint offers neither approve nor cancel
        expect(wrapper.find('.sprint-detail__approve').exists()).toBe(false);
        expect(wrapper.find('.sprint-detail__cancel').exists()).toBe(false);
    });

    it('hides Approve on already-approved sprints but still offers Cancel', async () => {
        global.fetch = mockApi({ show: sprint({ status: 'approved' }) });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        expect(wrapper.find('.sprint-detail__approve').exists()).toBe(false);
        expect(wrapper.find('.sprint-detail__cancel').exists()).toBe(true);
    });
});
