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

function mockFetchOnce(payload, { ok = true, status = 200 } = {}) {
    return vi.fn().mockResolvedValue({
        ok,
        status,
        json: () => Promise.resolve(payload),
    });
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
                { ...STANDING, id: 2, slug: 'devilsberg-os', name: 'DevilsbergOS', description: 'Agent.', status: 'active', repo_url: null, config: [] },
                { ...STANDING, id: 1, slug: 'kopplr-werkt', name: 'Kopplr Werkt', description: 'Brand.', status: 'active', repo_url: null, config: [] },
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
            data: [{ ...STANDING, id: 1, slug: 'x', name: 'X', description: '', status: 'active', repo_url: null, config: [] }],
        });
        await retry.trigger('click');
        await flushPromises();
        expect(wrapper.findAll('.card')).toHaveLength(1);
    });
});
