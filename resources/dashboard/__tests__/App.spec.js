import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import App from '../App.vue';
import { useProjectsStore } from '../stores/projects.js';

// The shell renders <router-link> and <router-view>; stub them so the
// component mounts without a real router. (Not named `global` — that would
// shadow Node's global object and break the fetch mock below.)
// A ProjectModal stub that emits `created` when its button is clicked, so the
// shell's list-append behaviour can be tested without the real modal/fetch.
const ProjectModalStub = {
    name: 'ProjectModal',
    emits: ['created', 'saved', 'close'],
    template: '<button class="modal-stub" @click="$emit(\'created\', { id: 9, slug: \'aaa-new\', name: \'AAA New\' })" />',
};

const mountGlobal = {
    // The shell keys <router-view> on $route.params.slug, falling back to
    // $route.path; provide both since these tests mount without a real router.
    mocks: { $route: { path: '/', params: {} } },
    stubs: {
        'router-link': { props: ['to'], template: '<a :href="to"><slot /></a>' },
        'router-view': { template: '<div />' },
        ProjectModal: ProjectModalStub,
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

async function mountShell(user = { name: 'Erik' }) {
    const wrapper = mount(App, { props: { user }, global: mountGlobal });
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
        // The store name-sorts the list (as the backend and Overview do), so the
        // sidebar shows DevilsbergOS before Kopplr Werkt regardless of fetch order.
        expect(projectLinks.map((a) => a.text())).toEqual(['DevilsbergOS', 'Kopplr Werkt']);
        expect(projectLinks[0].attributes('href')).toBe('/projects/devilsberg-os');
    });

    it('shows the add-project button only to admins', async () => {
        global.fetch = mockProjects();
        const asAdmin = await mountShell({ name: 'Erik', is_admin: true });
        expect(asAdmin.find('.dashboard-shell__add-project').exists()).toBe(true);

        global.fetch = mockProjects();
        const asMember = await mountShell({ name: 'Erik', is_admin: false });
        expect(asMember.find('.dashboard-shell__add-project').exists()).toBe(false);
    });

    it('reflects a project added to the store in the nav, sorted by name', async () => {
        global.fetch = mockProjects([
            { id: 2, slug: 'devilsberg-os', name: 'DevilsbergOS' },
        ]);
        const wrapper = await mountShell({ name: 'Erik', is_admin: true });

        // Creation flows through the projects store (the modal calls its create
        // action); the sidebar reads the store, so a new project shows reactively.
        useProjectsStore().upsert({ id: 9, slug: 'aaa-new', name: 'AAA New' });
        await flushPromises();

        const names = wrapper.findAll('.dashboard-shell__nav-project').map((a) => a.text());
        expect(names).toEqual(['AAA New', 'DevilsbergOS']);
    });
});
