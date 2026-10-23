import { describe, it, expect, vi, afterEach } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import ProjectDashboard from '../ProjectDashboard.vue';
import { useSubmissionsStore } from '../../../requests/stores/submissions.js';

function summary(overrides = {}) {
    return {
        // The request numbers come from the requests store; the summary's are ignored.
        requests: {
            to_decide: 99, bugs: 99, features: 99, oldest_at: null,
            in_progress: 99, done_this_week: 99, can_triage: true,
        },
        backlog: 16,
        sprints: { to_approve: 1, in_review: 1, can_decide: true },
        running_sprint: {
            slug: 'members', name: 'Members and Quick Fixes', status: 'in_progress',
            start_date: '2026-09-28', end_date: '2026-10-02',
            work_packages: { total: 7, done: 3, in_progress: 1, open: 3 },
            stories_accepted: 1,
            // The API sorts by title; the panel puts what needs the viewer first.
            stories: [
                { slug: 'adding-a-member', title: 'Adding a Member Sticks', status: 'in_sprint', work_packages: { total: 4, done: 1, in_progress: 1 } },
                { slug: 'empty-one', title: 'Empty One', status: 'in_sprint', work_packages: { total: 0, done: 0, in_progress: 0 } },
                { slug: 'request-modal', title: 'Request Modal Layout', status: 'done', work_packages: { total: 1, done: 1, in_progress: 0 } },
                { slug: 'sign-in', title: 'Sign In Twice', status: 'in_sprint', work_packages: { total: 2, done: 2, in_progress: 0 } },
            ],
        },
        ...overrides,
    };
}

// The project's requests, as the project layout loads them: two to decide (a
// bug and a feature), one in progress and three done this week.
function holdRequests() {
    const store = useSubmissionsStore();
    const recent = new Date(Date.now() - 24 * 60 * 60 * 1000).toJSON();
    [
        { id: 1, type: 'bug', status: 'new', created_at: '2026-10-04T12:00:00Z' },
        { id: 2, type: 'feature', status: 'new', created_at: '2026-10-05T12:00:00Z' },
        { id: 3, type: 'feature', status: 'promoted' },
        ...[4, 5, 6].map((id) => ({ id, type: 'bug', status: 'done', updated_at: recent })),
    ].forEach((row) => store.apply(row));
    return store;
}

async function mountWith(data) {
    holdRequests();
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

    it('does not fetch the numbers again when the dashboard is shown again', async () => {
        const first = await mountWith(summary());
        first.unmount();
        mount(ProjectDashboard, { props: { slug: 'memrego' }, global: { stubs: { RouterLink: RouterLinkStub } } });
        await flushPromises();

        expect(global.fetch).toHaveBeenCalledTimes(1);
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
        expect(tile(wrapper, 'Requests in progress').text()).toContain('1');
        expect(tile(wrapper, 'Requests in progress').text()).toContain('3 done this week');
        expect(tile(wrapper, 'Backlog').text()).toContain('16');
        expect(tile(wrapper, 'Sprints waiting for you').text()).toContain('1 to approve · 1 in review');
    });

    it('follows a change to a request without a fetch', async () => {
        const wrapper = await mountWith(summary());
        global.fetch.mockClear();

        useSubmissionsStore().apply({ id: 7, type: 'bug', status: 'new', created_at: '2026-10-06T12:00:00Z' });
        await flushPromises();

        expect(tile(wrapper, 'Requests to decide').text()).toContain('3');
        expect(tile(wrapper, 'Requests to decide').text()).toContain('2 bugs · 1 feature');
        expect(global.fetch).not.toHaveBeenCalled();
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

    it('shows the running sprint with its progress', async () => {
        const wrapper = await mountWith(summary());
        const panel = wrapper.get('[aria-label="Running sprint"]');

        expect(panel.text()).toContain('Members and Quick Fixes');
        expect(panel.text()).toContain('running');
        expect(panel.text()).toContain('3 / 7');
        expect(panel.text()).toContain('1 in progress · 3 open');
        // Sprint criteria are gone: the Definition of Done replaced them.
        expect(panel.text()).not.toContain('Criteria');
        expect(panel.text()).toContain('1 / 4');
        expect(panel.text()).toContain('1 ready for acceptance');
        // Both bars are the thin one.
        expect(panel.findAll('.progress')).toHaveLength(2);
        expect(panel.findAll('.progress--thin')).toHaveLength(2);
        const open = panel.findAllComponents(RouterLinkStub).find((l) => l.text() === 'Open sprint');
        expect(open.props('to')).toBe('/projects/memrego/sprints/members');
    });

    it('lists the stories as rows that open the story and say where it stands', async () => {
        const wrapper = await mountWith(summary());
        const panel = wrapper.get('[aria-label="Running sprint"]');
        const rows = panel.findAll('[data-sprint-stories] li');

        expect(panel.text()).toContain('Stories in this sprint');
        // Ready first, accepted last; the rest keep the API's order.
        expect(rows.map((r) => r.find('.row__clamp').text())).toEqual([
            'Sign In Twice', 'Adding a Member Sticks', 'Empty One', 'Request Modal Layout',
        ]);
        expect(rows.map((r) => r.find('.row__meta').text())).toEqual([
            'Ready for acceptance',
            '1 of 4 work packages done · 1 in progress',
            'No work packages',
            'Accepted',
        ]);
        const links = rows.map((r) => r.findComponent(RouterLinkStub));
        expect(links[0].props('to')).toBe('/projects/memrego/stories/sign-in');
        expect(links.every((l) => l.classes('row--link'))).toBe(true);
    });

    it('marks only the story that is ready for acceptance', async () => {
        const wrapper = await mountWith(summary());
        const rows = wrapper.findAll('[data-sprint-stories] li');

        expect(rows.map((r) => r.findComponent(RouterLinkStub).classes('row--ready'))).toEqual([true, false, false, false]);
    });

    it('leaves out the in-progress count when nothing is in progress', async () => {
        const wrapper = await mountWith(summary({
            running_sprint: {
                ...summary().running_sprint,
                stories: [{ slug: 'a', title: 'A', status: 'in_sprint', work_packages: { total: 3, done: 1, in_progress: 0 } }],
            },
        }));

        expect(wrapper.get('[data-sprint-stories] .row__meta').text()).toBe('1 of 3 work packages done');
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

