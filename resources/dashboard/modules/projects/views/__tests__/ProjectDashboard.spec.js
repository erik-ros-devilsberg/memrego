import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import ProjectDashboard from '../ProjectDashboard.vue';
import { useProjectsStore } from '../../stores/projects.js';
import { useSubmissionsStore } from '../../../requests/stores/submissions.js';
import { useStoriesStore } from '../../../stories/stores/stories.js';
import { useSprintsStore } from '../../../sprints/stores/sprints.js';
import { useWorkPackagesStore } from '../../../sprints/stores/workPackages.js';

// The dashboard is getters over the stores the project layout loads: nothing
// here fetches. The project row says what the viewer decides (`can.update`:
// a product owner or admin) and whether they see sprints.
const STAMP = '2026-10-01T10:00:00.000000Z';

function holdProject(overrides = {}) {
    useProjectsStore().apply({ id: 1, slug: 'memrego', name: 'Memrego', status: 'active', can: { update: true, view_sprints: true }, updated_at: STAMP, ...overrides });
}

// Two to decide (a bug and a feature), one in progress and three done this week.
function holdRequests() {
    const store = useSubmissionsStore();
    const recent = new Date(Date.now() - 24 * 60 * 60 * 1000).toJSON();
    [
        { id: 1, type: 'bug', status: 'new', created_at: '2026-10-04T12:00:00Z' },
        { id: 2, type: 'feature', status: 'new', created_at: '2026-10-05T12:00:00Z' },
        { id: 3, type: 'feature', status: 'promoted' },
        ...[4, 5, 6].map((id) => ({ id, type: 'bug', status: 'done', updated_at: recent })),
    ].forEach((row) => store.apply(row));
}

// Three stories not yet planned (backlog, shaping) and the running sprint's four.
function holdStories() {
    const store = useStoriesStore();
    [
        { id: 11, slug: 'b1', title: 'B1', status: 'backlog' },
        { id: 12, slug: 'b2', title: 'B2', status: 'backlog' },
        { id: 13, slug: 'b3', title: 'B3', status: 'shaping' },
        { id: 14, slug: 'arch', title: 'Archived', status: 'archived' },
        { id: 21, slug: 'adding-a-member', title: 'Adding a Member Sticks', status: 'in_sprint' },
        { id: 22, slug: 'empty-one', title: 'Empty One', status: 'in_sprint' },
        { id: 23, slug: 'request-modal', title: 'Request Modal Layout', status: 'done' },
        { id: 24, slug: 'sign-in', title: 'Sign In Twice', status: 'in_sprint' },
    ].forEach((row) => store.apply({ updated_at: STAMP, ...row }));
}

// One proposed, one in review, one done, and the running one with its stories.
function holdSprints({ running = true } = {}) {
    const store = useSprintsStore();
    store.$patch({ project: 'memrego', loaded: true });
    [
        { id: 1, slug: 'proposed', name: 'Proposed', status: 'proposed', start_date: '2026-10-05', stories: [] },
        { id: 2, slug: 'reviewed', name: 'Reviewed', status: 'review', start_date: '2026-09-21', stories: [] },
        { id: 3, slug: 'closed', name: 'Closed', status: 'done', start_date: '2026-09-14', stories: [] },
        running && {
            id: 4, slug: 'members', name: 'Members and Quick Fixes', status: 'in_progress',
            start_date: '2026-09-28', end_date: '2026-10-02',
            stories: [24, 21, 23, 22].map((id) => ({ id, outcome: null })),
        },
    ].filter(Boolean).forEach((row) => store.apply({ updated_at: STAMP, ...row }));
}

// The running sprint's seven work packages: four done, one in progress, two open.
function holdWorkPackages() {
    const store = useWorkPackagesStore();
    store.$patch({ project: 'memrego', loads: { members: 'loaded' } });
    [
        { id: 1, user_story_id: 21, status: 'done' },
        { id: 2, user_story_id: 21, status: 'in_progress' },
        { id: 3, user_story_id: 21, status: 'open' },
        { id: 4, user_story_id: 21, status: 'open' },
        { id: 5, user_story_id: 23, status: 'done' },
        { id: 6, user_story_id: 24, status: 'done' },
        { id: 7, user_story_id: 24, status: 'done' },
    ].forEach((row, i) => store.apply({ sprint_id: 4, position: i + 1, title: `W${row.id}`, updated_at: STAMP, ...row }));
}

function holdAll(options = {}) {
    holdProject(options.project);
    useSubmissionsStore().$patch({ project: 'memrego', loaded: true });
    useStoriesStore().$patch({ project: 'memrego', loaded: true });
    holdRequests();
    holdStories();
    holdSprints(options);
    holdWorkPackages();
}

async function mountDashboard() {
    const wrapper = mount(ProjectDashboard, {
        props: { slug: 'memrego' },
        global: { stubs: { RouterLink: RouterLinkStub } },
    });
    await flushPromises();
    return wrapper;
}

const tile = (wrapper, label) => wrapper.findAll('[data-stat]').find((t) => t.text().includes(label));

describe('ProjectDashboard', () => {
    beforeEach(() => { global.fetch = vi.fn(); });
    afterEach(() => vi.restoreAllMocks());

    it('reads the stores and fetches nothing', async () => {
        holdAll();
        await mountDashboard();

        expect(global.fetch).not.toHaveBeenCalled();
    });

    it('shows four tiles, each linking to where you act', async () => {
        holdAll();
        const wrapper = await mountDashboard();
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
        expect(tile(wrapper, 'Backlog').text()).toContain('3');
        expect(tile(wrapper, 'Sprints waiting for you').text()).toContain('2');
        expect(tile(wrapper, 'Sprints waiting for you').text()).toContain('1 to approve · 1 in review');
    });

    it('follows a change to a request, a story or a sprint without a fetch', async () => {
        holdAll();
        const wrapper = await mountDashboard();

        useSubmissionsStore().apply({ id: 7, type: 'bug', status: 'new', created_at: '2026-10-06T12:00:00Z' });
        useStoriesStore().apply({ id: 15, slug: 'b4', title: 'B4', status: 'backlog', updated_at: STAMP });
        useSprintsStore().apply({ id: 5, slug: 'another', name: 'Another', status: 'proposed', start_date: '2026-10-12', stories: [], updated_at: STAMP });
        await flushPromises();

        expect(tile(wrapper, 'Requests to decide').text()).toContain('3');
        expect(tile(wrapper, 'Requests to decide').text()).toContain('2 bugs · 1 feature');
        expect(tile(wrapper, 'Backlog').text()).toContain('4');
        expect(tile(wrapper, 'Sprints waiting for you').text()).toContain('2 to approve · 1 in review');
        expect(global.fetch).not.toHaveBeenCalled();
    });

    it('marks the tiles that need the viewer', async () => {
        holdAll();
        const wrapper = await mountDashboard();

        expect(tile(wrapper, 'Requests to decide').attributes('data-attention')).toBe('true');
        expect(tile(wrapper, 'Sprints waiting for you').attributes('data-attention')).toBe('true');
        expect(tile(wrapper, 'Backlog').attributes('data-attention')).toBe('false');
    });

    it('does not mark what the viewer cannot decide, or what is zero', async () => {
        holdAll({ project: { can: { update: false, view_sprints: true } } });
        const sprints = useSprintsStore();
        sprints.remove(1);
        sprints.remove(2);
        const wrapper = await mountDashboard();

        expect(tile(wrapper, 'Requests to decide').attributes('data-attention')).toBe('false');
        expect(tile(wrapper, 'Sprints waiting for you').text()).toContain('0');
        expect(tile(wrapper, 'Sprints waiting for you').attributes('data-attention')).toBe('false');
    });

    it('shows the running sprint with its progress, from its work packages', async () => {
        holdAll();
        const wrapper = await mountDashboard();
        const panel = wrapper.get('[aria-label="Running sprint"]');

        expect(panel.text()).toContain('Members and Quick Fixes');
        expect(panel.get('.panel-head .row__slug').text()).toBe('members');
        expect(panel.text()).toContain('running');
        expect(panel.text()).toContain('4 / 7');
        expect(panel.text()).toContain('1 in progress · 2 open');
        expect(panel.text()).toContain('1 / 4');
        expect(panel.text()).toContain('1 ready for acceptance');
        expect(panel.findAll('.progress--thin')).toHaveLength(2);
        // Four of seven done, one claimed: the claimed one pulses on the bar.
        const [work] = panel.findAll('.progress--thin');
        expect(work.get('.progress__fill').attributes('style')).toContain('width: 57%');
        expect(work.get('.progress__fill--claimed').attributes('style')).toContain('width: 14%');
        const open = panel.findAllComponents(RouterLinkStub).find((l) => l.text() === 'Open sprint');
        expect(open.props('to')).toBe('/projects/memrego/sprints/members');
    });

    it('lists the stories as rows that open the story and say where it stands', async () => {
        holdAll();
        const wrapper = await mountDashboard();
        const panel = wrapper.get('[aria-label="Running sprint"]');
        const rows = panel.findAll('[data-sprint-stories] li');

        expect(panel.text()).toContain('Stories in this sprint');
        // Ready first, accepted last; the rest by title.
        expect(rows.map((r) => r.find('.row__clamp').text())).toEqual([
            'Sign In Twice', 'Adding a Member Sticks', 'Empty One', 'Request Modal Layout',
        ]);
        expect(rows.map((r) => r.find('.row__meta').text())).toEqual([
            'Ready for acceptance',
            '1 of 4 work packages done · 1 in progress',
            'No work packages',
            'Accepted',
        ]);
        expect(rows.map((r) => r.findComponent(RouterLinkStub).classes('row--ready'))).toEqual([true, false, false, false]);
        expect(rows[0].findComponent(RouterLinkStub).props('to')).toBe('/projects/memrego/stories/sign-in');
    });

    it('follows a work package moving to done without a fetch', async () => {
        holdAll();
        const wrapper = await mountDashboard();

        useWorkPackagesStore().apply({ id: 2, sprint_id: 4, position: 2, title: 'W2', user_story_id: 21, status: 'done', updated_at: '2026-10-02T10:00:00.000000Z' });
        await flushPromises();

        const panel = wrapper.get('[aria-label="Running sprint"]');
        expect(panel.text()).toContain('5 / 7');
        expect(panel.text()).toContain('0 in progress · 2 open');
        expect(panel.findAll('[data-sprint-stories] .row__meta')[1].text()).toBe('2 of 4 work packages done');
        expect(global.fetch).not.toHaveBeenCalled();
    });

    it('hides the panel when no sprint is running or in review', async () => {
        holdAll({ running: false });
        useSprintsStore().remove(2);
        const wrapper = await mountDashboard();

        expect(wrapper.find('[aria-label="Running sprint"]').exists()).toBe(false);
        expect(wrapper.findAll('[data-stat]')).toHaveLength(4);
        expect(tile(wrapper, 'Sprints waiting for you').text()).toContain('1 to approve · 0 in review');
    });

    it('shows a sprint in review as the running one when none is in progress', async () => {
        holdAll({ running: false });
        const wrapper = await mountDashboard();

        expect(wrapper.get('[aria-label="Running sprint"]').text()).toContain('Reviewed');
    });

    it('waits for the lists, and offers a retry when one could not load', async () => {
        holdProject();
        useSubmissionsStore().$patch({ project: 'memrego', loaded: true });
        useSprintsStore().$patch({ project: 'memrego', loaded: true });
        const stories = useStoriesStore();
        stories.$patch({ project: 'memrego', loaded: false, error: false, loading: true });
        const wrapper = await mountDashboard();
        expect(wrapper.text()).toContain('Loading');

        stories.$patch({ loading: false, error: true });
        await flushPromises();
        expect(wrapper.text()).toContain('Could not load');

        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: [], meta: {} }) }));
        await wrapper.get('button').trigger('click');
        await flushPromises();
        expect(global.fetch).toHaveBeenCalledWith('/api/projects/memrego/stories', expect.anything());
        expect(wrapper.findAll('[data-stat]')).toHaveLength(4);
    });
});

// A stakeholder sees no sprints: no sprint tile, no running-sprint panel.
describe('ProjectDashboard for a stakeholder', () => {
    beforeEach(() => { global.fetch = vi.fn(); });
    afterEach(() => vi.restoreAllMocks());

    it('shows the request and backlog tiles and no sprint tile or panel', async () => {
        holdProject({ can: { update: false, view_sprints: false } });
        useSubmissionsStore().$patch({ project: 'memrego', loaded: true });
        useStoriesStore().$patch({ project: 'memrego', loaded: true });
        holdRequests();
        holdStories();
        const wrapper = await mountDashboard();

        expect(wrapper.findAll('[data-stat]').map((t) => t.find('.stat__label').text())).toEqual([
            'Requests to decide', 'Requests in progress', 'Backlog',
        ]);
        expect(wrapper.find('[aria-label="Running sprint"]').exists()).toBe(false);
        expect(global.fetch).not.toHaveBeenCalled();
    });
});
