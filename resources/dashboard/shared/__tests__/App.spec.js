import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import App from '../App.vue';
import { useAuthStore } from '../../modules/auth/stores/auth.js';
import { onLiveConnection, onLiveEvent, startLive, stopLive } from '../live.js';
import { useProjectsStore } from '../../modules/projects/stores/projects.js';
import { useLiveEventsStore } from '../../modules/live/stores/liveEvents.js';

vi.mock('../live.js', () => ({ startLive: vi.fn(), stopLive: vi.fn(), onLiveEvent: vi.fn(), onLiveConnection: vi.fn() }));

// The shell is just the page frame: it loads the projects for every page's
// header once someone is signed in. Who that is lives in the auth store.
const mountGlobal = {
    // The shell keys <router-view> on $route.params.slug, falling back to
    // $route.path; provide both since these tests mount without a real router.
    mocks: { $route: { path: '/', params: {} } },
    stubs: { 'router-view': { template: '<div class="page-stub" />' } },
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

    it('loads the visible projects once for a signed-in user', async () => {
        useAuthStore().user = { id: 1, name: 'Erik' };
        global.fetch = mockProjects();
        mount(App, { global: mountGlobal });
        await flushPromises();

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects');
    });

    it('loads nothing while signed out, and the projects as soon as someone signs in', async () => {
        const auth = useAuthStore();
        global.fetch = mockProjects();
        mount(App, { global: mountGlobal });
        await flushPromises();
        expect(global.fetch).not.toHaveBeenCalled();

        auth.user = { id: 1, name: 'Erik' };
        await flushPromises();

        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('opens the live connection for whoever signs in, and closes it on sign out', async () => {
        vi.clearAllMocks();
        const auth = useAuthStore();
        global.fetch = mockProjects();
        mount(App, { global: mountGlobal });
        await flushPromises();
        expect(startLive).not.toHaveBeenCalled();

        auth.user = { id: 7, name: 'Erik' };
        await flushPromises();
        expect(startLive).toHaveBeenCalledWith(7);

        auth.user = null;
        await flushPromises();
        expect(stopLive).toHaveBeenCalled();
    });

    it('hands every pushed project change to the projects store, whatever project is open', async () => {
        useAuthStore().user = { id: 1, name: 'Erik' };
        global.fetch = mockProjects();
        mount(App, { global: mountGlobal });
        await flushPromises();
        const projects = useProjectsStore();
        const take = vi.spyOn(projects, 'take').mockResolvedValue();
        const handler = onLiveEvent.mock.calls.at(-1)[0];

        const removed = { type: 'project', id: 3, slug: 'other', deleted: true };
        const story = { type: 'story', id: 9, slug: '01-a', deleted: false };
        handler({ project: 'other', messages: [], changes: [removed, story] });

        expect(take).toHaveBeenCalledWith(removed);
        expect(take).toHaveBeenCalledWith(story);
    });

    it('hands the live connection\'s state to the live events store, for the event log', async () => {
        useAuthStore().user = null;
        mount(App, { global: mountGlobal });
        const handler = onLiveConnection.mock.calls.at(-1)[0];

        handler({ status: 'offline', reason: 'unavailable', reconnected: false });

        expect(useLiveEventsStore().connection.status).toBe('offline');
    });

    it('shows the signed-in person\'s colour mode, and light once signed out', async () => {
        global.fetch = mockProjects();
        const auth = useAuthStore();
        auth.user = { id: 1, name: 'A', colour_mode: 'dark' };
        mount(App, { global: mountGlobal });
        await flushPromises();
        expect(document.documentElement.dataset.colourMode).toBe('dark');

        auth.user = { ...auth.user, colour_mode: 'light' };
        await flushPromises();
        expect(document.documentElement.dataset.colourMode).toBe('light');

        auth.user = { ...auth.user, colour_mode: 'dark' };
        await flushPromises();
        auth.user = null;
        await flushPromises();
        expect(document.documentElement.dataset.colourMode).toBe('light');
    });

    it('shows the signed-in person\'s theme, and the original once signed out', async () => {
        global.fetch = mockProjects();
        const auth = useAuthStore();
        auth.user = { id: 1, name: 'A', theme: '2027' };
        mount(App, { global: mountGlobal });
        await flushPromises();
        expect(document.documentElement.dataset.theme).toBe('2027');

        auth.user = { ...auth.user, theme: 'original' };
        await flushPromises();
        expect(document.documentElement.dataset.theme).toBe('original');

        auth.user = { ...auth.user, theme: '2027' };
        await flushPromises();
        auth.user = null;
        await flushPromises();
        expect(document.documentElement.dataset.theme).toBe('original');
    });
});
