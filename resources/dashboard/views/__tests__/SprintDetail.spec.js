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
        stories: [
            { id: 9, slug: '03-login', title: 'Login flow', status: 'in_sprint' },
        ],
        ...overrides,
    };
}

// Answer the show GET, and route the PATCH variants (base/approve/cancel/sign-off) through handlers.
function mockApi({ show, onPatch, onApprove, onCancel, onSignOff } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET') {
            return { ok: true, status: 200, json: async () => ({ data: show }) };
        }
        if (method === 'PATCH' && url.endsWith('/approve')) return onApprove(url);
        if (method === 'PATCH' && url.endsWith('/cancel')) return onCancel(url);
        if (method === 'PATCH' && url.endsWith('/sign-off')) return onSignOff(url);
        if (method === 'PATCH') return onPatch(url, JSON.parse(opts.body));
        throw new Error(`unexpected ${method} ${url}`);
    });
}

const mountOpts = (props = {}) => ({
    props: { slug: 'kopplr-werkt', sprintSlug: '01-first-sprint', ...props },
    global: { stubs: routerLinkStub },
});

// Locate an action button by its visible label.
const button = (wrapper, label) =>
    wrapper.findAll('button').find((b) => b.text() === label);

describe('SprintDetail.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('populates fields and the criteria checklist from the loaded sprint', async () => {
        global.fetch = mockApi({ show: sprint() });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        expect(wrapper.find('input[name="name"]').element.value).toBe('First sprint');
        expect(wrapper.find('textarea[name="goal"]').element.value).toBe('Ship the thing');
        expect(wrapper.findAll('.checklist--criteria .checklist__item')).toHaveLength(2);
        // Tasks are their own resource now; the old JSON checklist editor is gone.
        expect(wrapper.find('.checklist--tasks').exists()).toBe(false);
    });

    it('links each story through to its edit view', async () => {
        global.fetch = mockApi({ show: sprint() });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        const link = wrapper.find('.sprint-detail__story-list a');
        expect(link.attributes('href')).toBe('/projects/kopplr-werkt/stories/03-login');
        expect(link.text()).toContain('Login flow');
    });

    it('edits and removes criteria and saves them via PATCH, without tasks', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 200, json: async () => ({ data: sprint(body) }),
        }));
        global.fetch = mockApi({ show: sprint(), onPatch });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        // edit first criterion text
        await wrapper.find('.checklist--criteria .checklist__item .checklist__text').setValue('Edited one');
        // remove the second criterion
        const removes = wrapper.findAll('.checklist--criteria button').filter((b) => b.text() === 'Remove');
        await removes[1].trigger('click');

        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        const body = onPatch.mock.calls[0][1];
        expect(body.acceptance_criteria).toHaveLength(1);
        expect(body.acceptance_criteria[0]).toMatchObject({ text: 'Edited one' });
        expect(body).not.toHaveProperty('tasks');
        expect(wrapper.find('[role="status"]').text()).toContain('Saved');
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

        expect(wrapper.find('.field__error').text()).toContain('required');
    });

    it('approves via PATCH and reflects the new status without reload', async () => {
        const onApprove = vi.fn(async () => ({
            ok: true, status: 200, json: async () => ({ data: sprint({ status: 'approved' }) }),
        }));
        global.fetch = mockApi({ show: sprint({ status: 'proposed' }), onApprove });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        expect(button(wrapper, 'Approve')).toBeTruthy();
        await button(wrapper, 'Approve').trigger('click');
        await flushPromises();

        expect(onApprove).toHaveBeenCalledOnce();
        // approved sprints no longer offer Approve
        expect(button(wrapper, 'Approve')).toBeFalsy();
    });

    it('cancels only after confirmation', async () => {
        const onCancel = vi.fn(async () => ({
            ok: true, status: 200, json: async () => ({ data: sprint({ status: 'cancelled' }) }),
        }));
        global.fetch = mockApi({ show: sprint({ status: 'proposed' }), onCancel });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await button(wrapper, 'Cancel sprint').trigger('click');
        expect(onCancel).not.toHaveBeenCalled();

        await button(wrapper, 'Yes, cancel it').trigger('click');
        await flushPromises();

        expect(onCancel).toHaveBeenCalledOnce();
        // a cancelled sprint offers neither approve nor cancel
        expect(button(wrapper, 'Approve')).toBeFalsy();
        expect(button(wrapper, 'Cancel sprint')).toBeFalsy();
    });

    it('hides Approve on already-approved sprints but still offers Cancel', async () => {
        global.fetch = mockApi({ show: sprint({ status: 'approved' }) });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        expect(button(wrapper, 'Approve')).toBeFalsy();
        expect(button(wrapper, 'Cancel sprint')).toBeTruthy();
    });

    it('signs off a sprint in review and reflects done without reload', async () => {
        const onSignOff = vi.fn(async () => ({
            ok: true, status: 200, json: async () => ({ data: sprint({ status: 'done' }) }),
        }));
        global.fetch = mockApi({ show: sprint({ status: 'review' }), onSignOff });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        // A sprint in review is waiting for sign-off, not for approval.
        expect(button(wrapper, 'Approve')).toBeFalsy();
        await button(wrapper, 'Sign off').trigger('click');
        await flushPromises();

        expect(onSignOff).toHaveBeenCalledOnce();
        expect(button(wrapper, 'Sign off')).toBeFalsy();
        expect(button(wrapper, 'Send back')).toBeFalsy();
    });

    it('sends a sprint in review back to in progress', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 200, json: async () => ({ data: sprint({ status: body.status }) }),
        }));
        global.fetch = mockApi({ show: sprint({ status: 'review' }), onPatch });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await button(wrapper, 'Send back').trigger('click');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledWith(expect.stringMatching(/\/sprints\/01-first-sprint$/), { status: 'in_progress' });
        expect(button(wrapper, 'Sign off')).toBeFalsy();
    });

    it('offers Sign off and Send back only on sprints in review', async () => {
        global.fetch = mockApi({ show: sprint({ status: 'in_progress' }) });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        expect(button(wrapper, 'Sign off')).toBeFalsy();
        expect(button(wrapper, 'Send back')).toBeFalsy();
    });

    it('says so when sign-off is refused', async () => {
        const onSignOff = vi.fn(async () => ({ ok: false, status: 403, json: async () => ({ message: 'no' }) }));
        global.fetch = mockApi({ show: sprint({ status: 'review' }), onSignOff });
        const wrapper = mount(SprintDetail, mountOpts());
        await flushPromises();

        await button(wrapper, 'Sign off').trigger('click');
        await flushPromises();

        expect(wrapper.find('.field__error').text()).toContain('Could not sign off');
    });
});
