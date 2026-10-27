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
                { id: 2, slug: 'devilsberg-os', name: 'DevilsbergOS', description: 'Agent.', status: 'active', repo_url: null, config: [] },
                { id: 1, slug: 'kopplr-werkt', name: 'Kopplr Werkt', description: 'Brand.', status: 'active', repo_url: null, config: [] },
            ],
        });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        const cards = wrapper.findAll('.card');
        expect(cards).toHaveLength(2);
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

    it('keeps archived projects off the grid, behind one Archived card at the end', async () => {
        global.fetch = mockFetchOnce({
            data: [
                { id: 1, slug: 'live', name: 'Live', status: 'active' },
                { id: 2, slug: 'old', name: 'Old', status: 'archived' },
                { id: 3, slug: 'older', name: 'Older', status: 'archived' },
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
        global.fetch = mockFetchOnce({ data: [{ id: 1, slug: 'live', name: 'Live', status: 'active' }] });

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
            data: [{ id: 1, slug: 'x', name: 'X', description: '', status: 'active', repo_url: null, config: [] }],
        });
        await retry.trigger('click');
        await flushPromises();
        expect(wrapper.findAll('.card')).toHaveLength(1);
    });
});
