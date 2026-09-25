import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { inject } from 'vue';
import App from '../App.vue';

// The shell is now just the page frame: it loads the projects for every page's
// header and hands the signed-in user down. The header row, switcher and
// create modal are covered in their own specs.
const RouterViewStub = {
    setup() {
        const user = inject('user', null);
        return { user };
    },
    template: '<div class="page-stub">{{ user?.name }}</div>',
};

const mountGlobal = {
    // The shell keys <router-view> on $route.params.slug, falling back to
    // $route.path; provide both since these tests mount without a real router.
    mocks: { $route: { path: '/', params: {} } },
    stubs: { 'router-view': RouterViewStub },
};

function mockProjects(data = []) {
    return vi.fn().mockResolvedValue({
        ok: true,
        status: 200,
        json: () => Promise.resolve({ data }),
    });
}

describe('App shell', () => {
    afterEach(() => vi.restoreAllMocks());

    it('loads the visible projects once on mount', async () => {
        global.fetch = mockProjects();
        mount(App, { props: { user: { name: 'Erik' } }, global: mountGlobal });
        await flushPromises();

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects');
    });

    it('provides the signed-in user to the pages', async () => {
        global.fetch = mockProjects();
        const wrapper = mount(App, { props: { user: { name: 'Erik' } }, global: mountGlobal });
        await flushPromises();

        expect(wrapper.find('.page-stub').text()).toBe('Erik');
    });
});
