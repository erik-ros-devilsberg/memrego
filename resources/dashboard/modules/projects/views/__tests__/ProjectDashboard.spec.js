import { describe, it, expect, vi, afterEach } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import ProjectDashboard from '../ProjectDashboard.vue';

function summary(overrides = {}) {
    return {
        requests: {
            to_decide: 2, bugs: 1, features: 1, oldest_at: '2026-10-04T12:00:00Z',
            in_progress: 20, done_this_week: 3, can_triage: true,
        },
        backlog: 16,
        sprints: { to_approve: 1, in_review: 1, can_decide: true },
        running_sprint: {
            slug: 'members', name: 'Members and Quick Fixes', status: 'in_progress',
            start_date: '2026-09-28', end_date: '2026-10-02',
            work_packages: { total: 7, done: 3, in_progress: 1, open: 3 },
            stories_accepted: 2,
            stories: [
                { slug: 'adding-a-member', title: 'Adding a Member Sticks', status: 'in_sprint' },
                { slug: 'request-modal', title: 'Request Modal Layout', status: 'done' },
            ],
        },
        ...overrides,
    };
}

async function mountWith(data) {
    global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data }) }));
    const wrapper = mount(ProjectDashboard, {
        props: { slug: 'memrego' },
        global: { stubs: { RouterLink: RouterLinkStub } },
    });
    await flushPromises();
    return wrapper;
}

const tile = (wrapper, label) => wrapper.findAll('[data-stat]').find((t) => t.text().includes(label));

describe('ProjectDashboard', () => {
    afterEach(() => vi.restoreAllMocks());

    it('loads the numbers from the summary endpoint', async () => {
        await mountWith(summary());
        expect(global.fetch).toHaveBeenCalledWith('/api/projects/memrego/summary', expect.anything());
    });

    it('shows four tiles, each linking to where you act', async () => {
        const wrapper = await mountWith(summary());
        const links = wrapper.findAllComponents(RouterLinkStub).filter((l) => l.attributes('data-stat') !== undefined);

        expect(links.map((l) => l.props('to'))).toEqual([
            '/projects/memrego/requests?status=new',
            '/projects/memrego/requests',
            '/projects/memrego/stories?status=backlog',
            '/projects/memrego/sprints',
        ]);
        expect(tile(wrapper, 'Requests to decide').text()).toContain('2');
        expect(tile(wrapper, 'Requests to decide').text()).toContain('1 bug · 1 feature');
        expect(tile(wrapper, 'Requests to decide').text()).toContain('oldest');
        expect(tile(wrapper, 'Requests in progress').text()).toContain('3 done this week');
        expect(tile(wrapper, 'Backlog').text()).toContain('16');
        expect(tile(wrapper, 'Sprints waiting for you').text()).toContain('1 to approve · 1 in review');
    });

    it('marks the tiles that need the viewer', async () => {
        const wrapper = await mountWith(summary());

        expect(tile(wrapper, 'Requests to decide').attributes('data-attention')).toBe('true');
        expect(tile(wrapper, 'Sprints waiting for you').attributes('data-attention')).toBe('true');
        expect(tile(wrapper, 'Backlog').attributes('data-attention')).toBe('false');
    });

    it('does not mark what the viewer cannot decide, or what is zero', async () => {
        const wrapper = await mountWith(summary({
            requests: { ...summary().requests, can_triage: false },
            sprints: { to_approve: 0, in_review: 0, can_decide: true },
        }));

        expect(tile(wrapper, 'Requests to decide').attributes('data-attention')).toBe('false');
        expect(tile(wrapper, 'Sprints waiting for you').attributes('data-attention')).toBe('false');
    });

    it('shows the running sprint with its progress and stories', async () => {
        const wrapper = await mountWith(summary());
        const panel = wrapper.get('[aria-label="Running sprint"]');

        expect(panel.text()).toContain('Members and Quick Fixes');
        expect(panel.text()).toContain('running');
        expect(panel.text()).toContain('3 / 7');
        expect(panel.text()).toContain('1 in progress · 3 open');
        // Sprint criteria are gone: the Definition of Done replaced them.
        expect(panel.text()).not.toContain('Criteria');
        expect(panel.text()).toContain('2 / 2');
        expect(panel.text()).toContain('Adding a Member Sticks');
        // The stories carry no status pill: they are in this sprint by definition.
        expect(panel.text()).not.toContain('Accepted');
        expect(panel.text()).not.toMatch(/in sprint/i);
        expect(panel.findAll('[aria-label="Running sprint"] li .badge, [aria-label="Running sprint"] li .row__status')).toHaveLength(0);
        const open = panel.findAllComponents(RouterLinkStub).find((l) => l.text() === 'Open sprint');
        expect(open.props('to')).toBe('/projects/memrego/sprints/members');
    });

    it('hides the panel when no sprint is running', async () => {
        const wrapper = await mountWith(summary({ running_sprint: null }));

        expect(wrapper.find('[aria-label="Running sprint"]').exists()).toBe(false);
        expect(wrapper.findAll('[data-stat]')).toHaveLength(4);
    });

    it('offers a retry when the numbers cannot load', async () => {
        global.fetch = vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) }));
        const wrapper = mount(ProjectDashboard, {
            props: { slug: 'memrego' },
            global: { stubs: { RouterLink: RouterLinkStub } },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('Could not load');
        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: summary() }) }));
        await wrapper.get('button').trigger('click');
        await flushPromises();
        expect(wrapper.findAll('[data-stat]')).toHaveLength(4);
    });
});

// A stakeholder's summary carries no sprint data (no `sprints`, no running sprint).
describe('ProjectDashboard for a stakeholder', () => {
    afterEach(() => vi.restoreAllMocks());

    it('shows the request and backlog tiles and no sprint tile or panel', async () => {
        const { sprints, ...rest } = summary();
        const wrapper = await mountWith({ ...rest, running_sprint: null });

        expect(wrapper.findAll('[data-stat]').map((t) => t.find('.stat__label').text())).toEqual([
            'Requests to decide', 'Requests in progress', 'Backlog',
        ]);
        expect(wrapper.find('[aria-label="Running sprint"]').exists()).toBe(false);
    });
});

