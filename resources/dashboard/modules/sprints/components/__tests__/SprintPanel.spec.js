import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import SprintPanel from '../SprintPanel.vue';
import SprintCloseDialog from '../SprintCloseDialog.vue';

function sprint(overrides = {}) {
    return {
        id: 1, slug: 'members', name: 'Members and Quick Fixes', status: 'in_progress',
        goal: 'Adding a member works.', start_date: '2026-09-28', end_date: '2026-10-09',
        shaped_by_name: 'Erik', closed_by_name: null,
        work_packages_count: 7, work_packages_done_count: 2,
        stories: [
            { id: 1, slug: 'add-member', title: 'Adding a Member Sticks', status: 'in_sprint' },
            { id: 2, slug: 'modal', title: 'Request Modal Layout', status: 'done' },
        ],
        can: { update: true, approve: true, close: true, cancel: true },
        ...overrides,
    };
}

// GET sprint show answers `detail`; other GETs (lists) answer empty; writes
// are recorded and answered with the detail plus `after`.
function mockApi(detail, after = {}, workPackages = []) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        if (method === 'GET') {
            const data = url.endsWith(`/sprints/${detail.slug}`) ? detail
                : url.endsWith('/work-packages') ? workPackages : [];
            return { ok: true, status: 200, json: async () => ({ data }) };
        }
        writes.push({ method, url, body: opts.body ? JSON.parse(opts.body) : null });
        return { ok: true, status: 200, json: async () => ({ data: { ...detail, ...after } }) };
    });
    return writes;
}

async function mountPanel(detail, workPackages = []) {
    const writes = mockApi(detail, { status: 'in_progress' }, workPackages);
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

    it('a proposed sprint shows its goal, stories and plan, with Approve plan', async () => {
        const { wrapper, writes } = await mountPanel(sprint({ status: 'proposed' }));

        // Folded out under its row, which already carries the name.
        expect(wrapper.find('h2').exists()).toBe(false);
        expect(wrapper.find('.card').exists()).toBe(false);
        expect(wrapper.text()).toContain('shaped by Erik');
        expect(wrapper.text()).toContain('Adding a member works.');
        expect(wrapper.text()).toContain('Stories · 2');
        expect(wrapper.text()).toContain('7 work packages planned');
        expect(wrapper.text()).not.toContain('criteria');
        expect(openSprint(wrapper).props('to')).toBe('/projects/kw/sprints/members');

        await button(wrapper, 'Approve plan').trigger('click');
        await flushPromises();
        expect(writes[0]).toMatchObject({ method: 'PATCH', url: '/api/projects/kw/sprints/members/approve' });
        expect(wrapper.emitted('changed')).toBeTruthy();
    });

    it('offers no Approve plan to a viewer who may not approve', async () => {
        const { wrapper } = await mountPanel(sprint({ status: 'proposed', can: { update: true, approve: false, close: false, cancel: true } }));

        expect(button(wrapper, 'Approve plan')).toBeUndefined();
        expect(openSprint(wrapper).exists()).toBe(true);
    });

    it('an in-progress sprint shows progress, days left and its stories with status', async () => {
        vi.useFakeTimers({ now: new Date('2026-10-07T10:00:00'), toFake: ['Date'] });
        const { wrapper } = await mountPanel(sprint());
        vi.useRealTimers();

        expect(wrapper.text()).toContain('2 of 7 work packages done');
        expect(wrapper.text()).not.toContain('criteria');
        expect(wrapper.text()).toContain('2 days left');
        expect(wrapper.find('[role="progressbar"]').attributes('aria-valuenow')).toBe('29');
        expect(wrapper.text()).toContain('No work packages');
        expect(wrapper.text()).toContain('Accepted');
        // Every story not yet accepted shows a same-width pill, so the pills line up;
        // an accepted one shows its disabled Accepted button instead.
        const rows = wrapper.findAll('.rows .row');
        expect(rows.length).toBeGreaterThan(0);
        for (const row of rows) {
            expect(row.find('.badge.badge--fixed').exists() || button(row, 'Accepted') !== undefined).toBe(true);
        }
        expect(button(wrapper, 'Approve plan')).toBeUndefined();
        expect(button(wrapper, 'Sign off')).toBeUndefined();
    });

    it('offers Accept on each ready story, next to Sign off', async () => {
        const workPackages = [{ id: 1, status: 'done', story: { slug: 'add-member' } }];
        const { wrapper } = await mountPanel(sprint({ status: 'review' }), workPackages);

        const row = wrapper.findAll('.rows .row').find((r) => r.text().includes('Adding a Member Sticks'));
        expect(button(row, 'Accept')).toBeTruthy();
        expect(button(wrapper.findAll('.rows .row').find((r) => r.text().includes('Request Modal Layout')), 'Accept')).toBeUndefined();

        wrapper.findComponent({ name: 'StoryAccept' }).vm.$emit('accepted', { slug: 'add-member', status: 'done' });
        await flushPromises();
        const after = wrapper.findAll('.rows .row').find((r) => r.text().includes('Adding a Member Sticks'));
        expect(button(after, 'Accept')).toBeUndefined();
        expect(button(after, 'Accepted').attributes('disabled')).toBeDefined();
    });

    it('offers no Accept on a story with open work, nor to a viewer who may not close', async () => {
        const open = [{ id: 1, status: 'open', story: { slug: 'add-member' } }];
        const { wrapper } = await mountPanel(sprint({ status: 'review' }), open);
        expect(button(wrapper, 'Accept')).toBeUndefined();

        const done = [{ id: 1, status: 'done', story: { slug: 'add-member' } }];
        const developer = await mountPanel(sprint({ status: 'review', can: { update: true, close: false } }), done);
        expect(button(developer.wrapper, 'Accept')).toBeUndefined();
    });

    it('offers Accept on a ready story in the sign-off dialog too', async () => {
        const workPackages = [{ id: 1, status: 'done', story: { slug: 'add-member' } }];
        const { wrapper } = await mountPanel(sprint({ status: 'review' }), workPackages);

        await button(wrapper, 'Sign off').trigger('click');
        await flushPromises();
        const dialog = wrapper.findComponent(SprintCloseDialog);
        expect(button(dialog, 'Accept')).toBeTruthy();

        dialog.vm.$emit('accepted', { slug: 'add-member', status: 'done' });
        await flushPromises();
        expect(wrapper.findComponent(SprintCloseDialog).text()).toContain('Every story is accepted.');
    });

    it('a sprint in review offers Sign off, which opens the close dialog', async () => {
        const { wrapper } = await mountPanel(sprint({ status: 'review' }));

        expect(wrapper.text()).toContain('ready for review');
        await button(wrapper, 'Sign off').trigger('click');
        await flushPromises();
        expect(wrapper.findComponent(SprintCloseDialog).exists()).toBe(true);
    });

    it('signing off closes with no choices and reports the change', async () => {
        const { wrapper, writes } = await mountPanel(sprint({ status: 'review' }));
        await button(wrapper, 'Sign off').trigger('click');
        await flushPromises();

        // The dialog lists the story that goes back to the backlog.
        expect(wrapper.findComponent(SprintCloseDialog).text()).toContain('Adding a Member Sticks');
        wrapper.findComponent(SprintCloseDialog).vm.$emit('confirm');
        await flushPromises();

        expect(writes[0]).toEqual({ method: 'PATCH', url: '/api/projects/kw/sprints/members/close', body: null });
        expect(wrapper.findComponent(SprintCloseDialog).exists()).toBe(false);
        expect(wrapper.emitted('changed')).toBeTruthy();
    });

    it('with every story accepted, Sign off closes at once, without the dialog', async () => {
        const accepted = [{ id: 2, slug: 'modal', title: 'Request Modal Layout', status: 'done' }];
        const { wrapper, writes } = await mountPanel(sprint({ status: 'review', stories: accepted }));

        await button(wrapper, 'Sign off').trigger('click');
        await flushPromises();

        expect(wrapper.findComponent(SprintCloseDialog).exists()).toBe(false);
        expect(writes[0]).toEqual({ method: 'PATCH', url: '/api/projects/kw/sprints/members/close', body: null });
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

describe('SprintPanel.vue live updates', () => {
    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    it('picks up new progress within ten seconds', async () => {
        vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval'] });
        const { wrapper } = await mountPanel(sprint());
        mockApi(sprint({ work_packages_done_count: 6 }));

        vi.advanceTimersByTime(10000);
        await flushPromises();

        expect(wrapper.text()).toContain('6 of 7');
    });
});

describe('SprintPanel.vue running indicator', () => {
    afterEach(() => vi.restoreAllMocks());

    it('moves the progress line while the sprint runs, not once it is in review', async () => {
        const running = await mountPanel(sprint());
        expect(running.wrapper.find('.progress--live').exists()).toBe(true);

        const review = await mountPanel(sprint({ status: 'review' }));
        expect(review.wrapper.find('.progress').exists()).toBe(true);
        expect(review.wrapper.find('.progress--live').exists()).toBe(false);
    });
});

describe('SprintPanel.vue stories', () => {
    afterEach(() => vi.restoreAllMocks());

    it('lists the stories as plain text: more about a story is on the sprint page', async () => {
        const { wrapper } = await mountPanel(sprint());

        expect(wrapper.text()).toContain('Adding a Member Sticks');
        expect(wrapper.findAllComponents(RouterLinkStub).map((l) => l.text())).toEqual(['Open sprint']);
    });
});

describe('SprintPanel.vue story pills', () => {
    afterEach(() => vi.restoreAllMocks());

    it('shows each story\'s progress, not "In sprint"', async () => {
        const { wrapper } = await mountPanel(sprint({ can: { update: true, approve: false, close: false, cancel: false } }), [
            { id: 1, status: 'done', story: { slug: 'add-member' } },
            { id: 2, status: 'open', story: { slug: 'add-member' } },
        ]);
        const pills = wrapper.findAll('.badge').map((b) => b.text());

        expect(pills).toContain('1 of 2 done');
        expect(pills).toContain('Done');
        expect(pills).not.toContain('In sprint');
    });
});
