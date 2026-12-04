import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import Overview from '../Overview.vue';

// The header row has its own spec; stub it so these tests stay on the grid.
const stubGlobalRouterLink = {
    global: {
        stubs: {
            AppHeader: true,
            'router-link': {
                props: ['to'],
                template: '<a :href="to"><slot /></a>',
            },
        },
    },
};

// What every project row carries besides its identity: the overview card's
// counts and the running work. Nothing going on, unless a test says otherwise.
const STANDING = { counts: { requests: 0, stories: 0, sprints: 0 }, work: { total: 0, done: 0, in_progress: 0 } };

// The projects answer `payload`; the upcoming milestones answer `milestones`.
function mockFetchOnce(payload, { ok = true, status = 200 } = {}, milestones = []) {
    return vi.fn((url) => Promise.resolve(url.startsWith('/api/milestones')
        ? { ok: true, status: 200, json: () => Promise.resolve({ data: milestones }) }
        : { ok, status, json: () => Promise.resolve(payload) }));
}

describe('Overview.vue', () => {
    afterEach(() => {
        vi.restoreAllMocks();
    });

    it('shows a loading state before the fetch resolves', () => {
        global.fetch = vi.fn(() => new Promise(() => {})); // never resolves
        const wrapper = mount(Overview, stubGlobalRouterLink);
        expect(wrapper.text()).toContain('Loading projects');
    });

    it('renders a flat, ungrouped card list after a successful fetch', async () => {
        global.fetch = mockFetchOnce({
            data: [
                { ...STANDING, id: 2, slug: 'devilsberg-os', name: 'DevilsbergOS', description: 'Agent.', status: 'active' },
                { ...STANDING, id: 1, slug: 'kopplr-werkt', name: 'Kopplr Werkt', description: 'Brand.', status: 'active' },
            ],
        });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        const cards = wrapper.findAll('.card');
        expect(cards).toHaveLength(2);
        // The same column width as every other page.
        expect(wrapper.get('section').classes()).toContain('list-page');
        expect(wrapper.text()).toContain('Kopplr Werkt');
        expect(wrapper.text()).toContain('DevilsbergOS');
        // Flat list — no kind grouping and no kind badge.
        expect(wrapper.find('.projects-overview__group-title').exists()).toBe(false);
        expect(wrapper.find('.badge').exists()).toBe(false);
        // Rendered alphabetically by name regardless of payload order.
        const titles = wrapper.findAll('.card__title').map((t) => t.text());
        expect(titles).toEqual(['DevilsbergOS', 'Kopplr Werkt']);
        // Each card carries its slug under the title.
        expect(wrapper.findAll('.card__slug').map((s) => s.text())).toEqual(['devilsberg-os', 'kopplr-werkt']);
        // The whole card is the link to the per-project detail route (story 08).
        expect(cards[0].attributes('href')).toBe('/projects/devilsberg-os');
    });

    it('says on every card where the project stands: counts and a bar with claimed work', async () => {
        global.fetch = mockFetchOnce({
            data: [
                {
                    id: 1, slug: 'busy', name: 'Busy', status: 'active',
                    counts: { requests: 2, stories: 3, sprints: 1 },
                    work: { total: 4, done: 2, in_progress: 1 },
                },
                {
                    id: 2, slug: 'quiet', name: 'Quiet', status: 'active',
                    counts: { requests: 1, stories: 0, sprints: 0 },
                    work: { total: 0, done: 0, in_progress: 0 },
                },
            ],
        });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        const [busy, quiet] = wrapper.findAll('.card');
        expect(busy.text()).toContain('2 requests · 3 stories · 1 sprint');
        expect(quiet.text()).toContain('1 request · 0 stories · 0 sprints');

        // Every project has its bar, also one with nothing running.
        expect(wrapper.findAll('.card .progress')).toHaveLength(2);
        expect(busy.get('.progress').attributes('aria-valuenow')).toBe('50');
        expect(busy.get('.progress__fill').attributes('style')).toContain('width: 50%');
        expect(busy.get('.progress__fill--claimed').attributes('style')).toContain('width: 25%');
        expect(quiet.get('.progress').attributes('aria-valuenow')).toBe('0');
        expect(quiet.find('.progress__fill--claimed').exists()).toBe(false);
    });

    it('puts the projects with the most open requests and stories first, then by name', async () => {
        const at = (requests, stories) => ({ ...STANDING, counts: { requests, stories, sprints: 9 } });
        global.fetch = mockFetchOnce({
            data: [
                { ...at(1, 1), id: 1, slug: 'alpha', name: 'Alpha', status: 'active' },
                { ...at(0, 5), id: 2, slug: 'bravo', name: 'Bravo', status: 'active' },
                { ...at(2, 0), id: 3, slug: 'charlie', name: 'Charlie', status: 'active' },
                { ...at(3, 0), id: 4, slug: 'delta', name: 'Delta', status: 'active' },
            ],
        });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        // Sprints do not count; Alpha and Charlie tie at 2 and keep name order.
        expect(wrapper.findAll('.card__title').map((t) => t.text())).toEqual(['Bravo', 'Delta', 'Alpha', 'Charlie']);
    });

    it('lists the upcoming milestones earliest first, each with its date and project, linked to its roadmap', async () => {
        global.fetch = mockFetchOnce({ data: [{ ...STANDING, id: 1, slug: 'live', name: 'Live', status: 'active' }] }, {}, [
            { id: 7, title: 'Beta', target_date: '2026-12-15', roadmap: { id: 3, name: 'Plan A' }, project: { slug: 'live', name: 'Live' } },
            { id: 8, title: 'Launch', target_date: '2027-02-01', roadmap: { id: 3, name: 'Plan A' }, project: { slug: 'live', name: 'Live' } },
        ]);

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        expect(global.fetch).toHaveBeenCalledWith('/api/milestones', expect.anything());
        const rows = wrapper.findAll('[data-milestones] .row');
        expect(rows.map((r) => r.get('.row__title').text())).toEqual(['Beta', 'Launch']);
        expect(rows[0].text()).toContain('Live');
        expect(rows[0].text()).toContain('2026');
        expect(rows[0].attributes('href')).toBe('/projects/live/roadmaps?roadmap=3');
        // Beside the cards' centre column, not above the cards.
        const aside = wrapper.get('[data-milestones]');
        expect(aside.element.tagName).toBe('ASIDE');
        expect(aside.classes()).toContain('with-aside__side');
        expect(wrapper.get('.with-aside__main').find('[data-milestones]').exists()).toBe(false);
    });

    it('marks a past-due milestone and lists an undated one without a date', async () => {
        global.fetch = mockFetchOnce({ data: [{ ...STANDING, id: 1, slug: 'live', name: 'Live', status: 'active' }] }, {}, [
            { id: 7, title: 'Alpha', target_date: '2026-11-01', overdue: true, roadmap: { id: 3, name: 'Plan A' }, project: { slug: 'live', name: 'Live' } },
            { id: 8, title: 'Someday', target_date: null, overdue: false, roadmap: { id: 3, name: 'Plan A' }, project: { slug: 'live', name: 'Live' } },
        ]);

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        const rows = wrapper.findAll('[data-milestones] .row');
        expect(rows[0].get('.badge').text()).toBe('Past due');
        expect(rows[1].find('.badge').exists()).toBe(false);
        expect(rows[1].get('.row__meta').text()).toBe('Live');
    });

    it('offers Projects and Milestones tabs that choose the panel shown on a narrow screen', async () => {
        global.fetch = mockFetchOnce({ data: [{ ...STANDING, id: 1, slug: 'live', name: 'Live', status: 'active' }] }, {}, [
            { id: 7, title: 'Beta', target_date: '2026-12-15', roadmap: { id: 3, name: 'Plan A' }, project: { slug: 'live', name: 'Live' } },
        ]);

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        const tabs = wrapper.findAll('.with-aside__tabs [role="tab"]');
        expect(tabs.map((t) => t.text())).toEqual(['Projects', 'Milestones']);
        expect(tabs[0].attributes('aria-selected')).toBe('true');
        expect(wrapper.get('.with-aside').classes()).not.toContain('with-aside--side');

        await tabs[1].trigger('click');
        expect(tabs[1].attributes('aria-selected')).toBe('true');
        expect(wrapper.get('.with-aside').classes()).toContain('with-aside--side');

        await tabs[0].trigger('click');
        expect(wrapper.get('.with-aside').classes()).not.toContain('with-aside--side');
    });

    it('shows no milestone list when none is coming up', async () => {
        global.fetch = mockFetchOnce({ data: [{ ...STANDING, id: 1, slug: 'live', name: 'Live', status: 'active' }] });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        expect(wrapper.find('[data-milestones]').exists()).toBe(false);

        // The Milestones tab (narrow screens) says so.
        await wrapper.findAll('.with-aside__tabs [role="tab"]')[1].trigger('click');
        expect(wrapper.get('[data-milestones]').text()).toContain('No upcoming milestones.');
    });

    it('keeps archived projects off the grid, behind one Archived card at the end', async () => {
        global.fetch = mockFetchOnce({
            data: [
                { ...STANDING, id: 1, slug: 'live', name: 'Live', status: 'active' },
                { ...STANDING, id: 2, slug: 'old', name: 'Old', status: 'archived' },
                { ...STANDING, id: 3, slug: 'older', name: 'Older', status: 'archived' },
            ],
        });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        const cards = wrapper.findAll('.card');
        expect(cards.map((c) => c.find('.card__title').text())).toEqual(['Live', 'Archived']);
        expect(cards[1].attributes('href')).toBe('/archived');
        expect(cards[1].text()).toContain('2 projects');
    });

    it('narrows the project cards by name as you type, case ignored, and says when none match', async () => {
        global.fetch = mockFetchOnce({
            data: [
                { ...STANDING, id: 1, slug: 'kopplr-werkt', name: 'Kopplr Werkt', status: 'active' },
                { ...STANDING, id: 2, slug: 'devilsberg-os', name: 'DevilsbergOS', status: 'active' },
            ],
        });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();
        const titles = () => wrapper.findAll('.card__title').map((t) => t.text());
        const filter = wrapper.get('input[type="search"][aria-label="Filter projects"]');

        await filter.setValue('KOPP');
        expect(titles()).toEqual(['Kopplr Werkt']);
        expect(wrapper.text()).not.toContain('No projects match');

        await filter.setValue('nothing');
        expect(titles()).toEqual([]);
        expect(wrapper.text()).toContain('No projects match');

        await filter.setValue('');
        expect(titles()).toEqual(['DevilsbergOS', 'Kopplr Werkt']);
    });

    it('shows no Archived card when nothing is archived', async () => {
        global.fetch = mockFetchOnce({ data: [{ ...STANDING, id: 1, slug: 'live', name: 'Live', status: 'active' }] });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        expect(wrapper.findAll('.card__title').map((t) => t.text())).toEqual(['Live']);
    });

    it('shows an empty state when no projects are visible', async () => {
        global.fetch = mockFetchOnce({ data: [] });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        expect(wrapper.text()).toContain('No projects visible');
        expect(wrapper.findAll('.card')).toHaveLength(0);
    });

    it('shows an error state with a retry button when the fetch fails', async () => {
        global.fetch = mockFetchOnce({}, { ok: false, status: 500 });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        expect(wrapper.text()).toContain('Could not load projects');
        const retry = wrapper.findAll('button').find((b) => b.text() === 'Retry');
        expect(retry).toBeTruthy();

        // Retry re-runs the fetch; this time it succeeds.
        global.fetch = mockFetchOnce({
            data: [{ ...STANDING, id: 1, slug: 'x', name: 'X', description: '', status: 'active' }],
        });
        await retry.trigger('click');
        await flushPromises();
        expect(wrapper.findAll('.card')).toHaveLength(1);
    });
});
