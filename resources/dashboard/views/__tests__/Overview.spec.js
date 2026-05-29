import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import Overview from '../Overview.vue';

const stubGlobalRouterLink = {
    global: {
        stubs: {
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

    it('renders a card per project grouped by kind after a successful fetch', async () => {
        global.fetch = mockFetchOnce({
            data: [
                { id: 1, slug: 'kopplr-werkt', name: 'Kopplr Werkt', description: 'Brand.', kind: 'brand', status: 'active', repo_url: null, config: [] },
                { id: 2, slug: 'devilsberg-os', name: 'DevilsbergOS', description: 'Agent.', kind: 'agentic', status: 'active', repo_url: null, config: [] },
            ],
        });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        const cards = wrapper.findAll('.project-card');
        expect(cards).toHaveLength(2);
        expect(wrapper.text()).toContain('Kopplr Werkt');
        expect(wrapper.text()).toContain('DevilsbergOS');
        // Link points at the per-project detail route (story 08).
        expect(wrapper.find('.project-card__link').attributes('href')).toBe('/projects/kopplr-werkt');
    });

    it('shows an empty state when no projects are visible', async () => {
        global.fetch = mockFetchOnce({ data: [] });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        expect(wrapper.text()).toContain('No projects visible');
        expect(wrapper.findAll('.project-card')).toHaveLength(0);
    });

    it('shows an error state with a retry button when the fetch fails', async () => {
        global.fetch = mockFetchOnce({}, { ok: false, status: 500 });

        const wrapper = mount(Overview, stubGlobalRouterLink);
        await flushPromises();

        expect(wrapper.text()).toContain('Could not load projects');
        const retry = wrapper.find('.projects-overview__retry');
        expect(retry.exists()).toBe(true);

        // Retry re-runs the fetch; this time it succeeds.
        global.fetch = mockFetchOnce({
            data: [{ id: 1, slug: 'x', name: 'X', description: '', kind: 'oss', status: 'active', repo_url: null, config: [] }],
        });
        await retry.trigger('click');
        await flushPromises();
        expect(wrapper.findAll('.project-card')).toHaveLength(1);
    });
});
