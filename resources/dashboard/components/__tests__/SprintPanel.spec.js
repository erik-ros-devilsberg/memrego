import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import SprintPanel from '../SprintPanel.vue';
import SprintCloseDialog from '../SprintCloseDialog.vue';

function sprint(overrides = {}) {
    return {
        id: 1, slug: 'members', name: 'Members and Quick Fixes', status: 'in_progress',
        goal: 'Adding a member works.', start_date: '2026-09-28', end_date: '2026-10-09',
        shaped_by_name: 'Erik', closed_by_name: null,
        acceptance_criteria: [{ text: 'a', done: true }, { text: 'b', done: false }, { text: 'c', done: false }],
        work_packages_count: 7, work_packages_done_count: 2,
        stories: [
            { id: 1, slug: 'add-member', title: 'Adding a Member Sticks', status: 'in_sprint' },
            { id: 2, slug: 'modal', title: 'Request Modal Layout', status: 'done' },
        ],
        can: { update: true, approve: true, close: true },
        ...overrides,
    };
}

// GET sprint show answers `detail`; other GETs (lists) answer empty; writes
// are recorded and answered with the detail plus `after`.
function mockApi(detail, after = {}) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        if (method === 'GET') {
            const data = url.endsWith(`/sprints/${detail.slug}`) ? detail : [];
            return { ok: true, status: 200, json: async () => ({ data }) };
        }
        writes.push({ method, url, body: opts.body ? JSON.parse(opts.body) : null });
        return { ok: true, status: 200, json: async () => ({ data: { ...detail, ...after } }) };
    });
    return writes;
}

async function mountPanel(detail) {
    const writes = mockApi(detail, { status: 'approved' });
    const wrapper = mount(SprintPanel, {
        props: { slug: 'kw', sprintSlug: detail.slug },
        global: { stubs: { RouterLink: RouterLinkStub } },
    });
    await flushPromises();
    return { wrapper, writes };
}

const button = (wrapper, text) => wrapper.findAll('button').find((b) => b.text() === text);
const openSprint = (wrapper) => wrapper.findAllComponents(RouterLinkStub).find((l) => l.text() === 'Open sprint');

describe('SprintPanel.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('a proposed sprint shows its goal, stories and plan, with Approve', async () => {
        const { wrapper, writes } = await mountPanel(sprint({ status: 'proposed' }));

        expect(wrapper.get('h2').text()).toBe('Members and Quick Fixes');
        expect(wrapper.text()).toContain('shaped by Erik');
        expect(wrapper.text()).toContain('Adding a member works.');
        expect(wrapper.text()).toContain('Stories · 2');
        expect(wrapper.text()).toContain('3 acceptance criteria · 7 work packages planned');
        expect(openSprint(wrapper).props('to')).toBe('/projects/kw/sprints/members');

        await button(wrapper, 'Approve').trigger('click');
        await flushPromises();
        expect(writes[0]).toMatchObject({ method: 'PATCH', url: '/api/projects/kw/sprints/members/approve' });
        expect(wrapper.emitted('changed')).toBeTruthy();
    });

    it('offers no Approve to a viewer who may not approve', async () => {
        const { wrapper } = await mountPanel(sprint({ status: 'proposed', can: { update: true, approve: false, close: false } }));

        expect(button(wrapper, 'Approve')).toBeUndefined();
        expect(openSprint(wrapper).exists()).toBe(true);
    });

    it('an in-progress sprint shows progress, days left and its stories with status', async () => {
        vi.useFakeTimers({ now: new Date('2026-10-07T10:00:00'), toFake: ['Date'] });
        const { wrapper } = await mountPanel(sprint());
        vi.useRealTimers();

        expect(wrapper.text()).toContain('2 of 7 work packages done · 1 of 3 criteria met');
        expect(wrapper.text()).toContain('2 days left');
        expect(wrapper.find('[role="progressbar"]').attributes('aria-valuenow')).toBe('29');
        expect(wrapper.text()).toContain('In sprint');
        expect(wrapper.text()).toContain('Done');
        expect(button(wrapper, 'Approve')).toBeUndefined();
        expect(button(wrapper, 'Sign off')).toBeUndefined();
    });

    it('a sprint in review offers Sign off, which opens the close dialog', async () => {
        const { wrapper } = await mountPanel(sprint({ status: 'review' }));

        expect(wrapper.text()).toContain('waiting for sign-off');
        await button(wrapper, 'Sign off').trigger('click');
        await flushPromises();
        expect(wrapper.findComponent(SprintCloseDialog).exists()).toBe(true);
    });

    it('signing off sends the choices to close and reports the change', async () => {
        const { wrapper, writes } = await mountPanel(sprint({ status: 'review' }));
        await button(wrapper, 'Sign off').trigger('click');
        await flushPromises();

        wrapper.findComponent(SprintCloseDialog).vm.$emit('confirm', { unfinished: { 'add-member': 'accept' } });
        await flushPromises();

        expect(writes[0]).toEqual({ method: 'PATCH', url: '/api/projects/kw/sprints/members/close', body: { unfinished: { 'add-member': 'accept' } } });
        expect(wrapper.findComponent(SprintCloseDialog).exists()).toBe(false);
        expect(wrapper.emitted('changed')).toBeTruthy();
    });

    it('a done sprint is a record of what it delivered', async () => {
        const { wrapper } = await mountPanel(sprint({ status: 'done', closed_by_name: 'Erik', closed_at: '2026-09-25T10:00:00Z' }));

        expect(wrapper.text()).toContain('signed off by Erik');
        expect(wrapper.text()).toContain('Delivered');
        expect(wrapper.text()).toContain('Request Modal Layout');
        expect(wrapper.text()).not.toContain('Adding a Member Sticks');
        expect(button(wrapper, 'Sign off')).toBeUndefined();
    });
});
