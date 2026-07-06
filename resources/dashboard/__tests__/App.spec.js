import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import App from '../App.vue';

// The shell renders <router-link> and <router-view>; stub them so the
// component mounts without a real router. (Not named `global` — that would
// shadow Node's global object and break the fetch mock below.)
const mountGlobal = {
    stubs: {
        'router-link': { props: ['to'], template: '<a :href="to"><slot /></a>' },
        'router-view': { template: '<div />' },
    },
};

// The shell fetches the visible projects to build its nav; answer that call.
function mockProjects(data = []) {
    return vi.fn().mockResolvedValue({
        ok: true,
        status: 200,
        json: () => Promise.resolve({ data }),
    });
}

async function mountShell() {
    const wrapper = mount(App, { props: { user: { name: 'Erik' } }, global: mountGlobal });
    await flushPromises();
    return wrapper;
}

describe('App shell', () => {
    afterEach(() => vi.restoreAllMocks());

    it('renders the white Devilsberg logo larger than the old 32px', async () => {
        global.fetch = mockProjects();
        const logo = (await mountShell()).find('.dashboard-shell__brand img');
        expect(logo.exists()).toBe(true);
        expect(logo.attributes('src')).toContain('minimal-white');
        expect(logo.attributes('alt')).toMatch(/devilsberg/i);
        expect(Number(logo.attributes('height'))).toBeGreaterThan(32);
    });

    it('keeps the Overview nav link but drops the generic Projects link', async () => {
        global.fetch = mockProjects();
        const wrapper = await mountShell();
        const navLinks = wrapper.findAll('.dashboard-shell__nav a').map((a) => a.text());
        expect(navLinks).toContain('Overview');
        expect(navLinks).not.toContain('Projects');
    });

    it('lists a nav link per visible project', async () => {
        global.fetch = mockProjects([
            { id: 1, slug: 'kopplr-werkt', name: 'Kopplr Werkt' },
            { id: 2, slug: 'devilsberg-os', name: 'DevilsbergOS' },
        ]);
        const wrapper = await mountShell();

        // A "Projects" header labels the list of project links.
        expect(wrapper.find('.dashboard-shell__nav-heading').text()).toBe('Projects');

        const projectLinks = wrapper.findAll('.dashboard-shell__nav-project');
        expect(projectLinks).toHaveLength(2);
        expect(projectLinks.map((a) => a.text())).toEqual(['Kopplr Werkt', 'DevilsbergOS']);
        expect(projectLinks[0].attributes('href')).toBe('/projects/kopplr-werkt');
    });
});
