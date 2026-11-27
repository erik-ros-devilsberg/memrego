import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import { routes } from '../../../../shared/router.js';
import { startLive, stopLive } from '../../../../shared/live.js';
import { useLiveEventsStore } from '../../../live/stores/liveEvents.js';
import { useSprintsStore } from '../../../sprints/stores/sprints.js';
import { useWorkPackagesStore } from '../../../sprints/stores/workPackages.js';
import { useStoriesStore } from '../../../stories/stores/stories.js';
import { useSubmissionsStore } from '../../../requests/stores/submissions.js';
import { useMembersStore } from '../../../settings/stores/members.js';
import { useRoadmapsStore } from '../../../roadmaps/stores/roadmaps.js';

const PROJECT_URL = '/api/projects/kopplr-werkt';

function project(overrides = {}) {
    return {
        id: 1,
        slug: 'kopplr-werkt',
        name: 'Kopplr Werkt',
        description: 'A brand.',
        status: 'active',
        role: 'product-owner',
        can: { update: true, view_sprints: true, view_roadmaps: true },
        ...overrides,
    };
}

function json(body, status = 200) {
    return { ok: status < 400, status, json: async () => body };
}

// The layout loads the project; child pages load their own collections or
// records. Answer the collections empty and single records with a stub so the
// tests stay on the layout's own behaviour.
function mockApi({ projectStatus = 200, projectOverrides = {}, sprints = [] } = {}) {
    return vi.fn(async (url) => {
        if (url === PROJECT_URL) {
            return projectStatus === 200 ? json({ data: project(projectOverrides) }) : json({}, projectStatus);
        }
        if (url.endsWith('/sprints')) {
            return json({ data: sprints, meta: { can_create: false } });
        }
        if (/\/(stories|submissions)$/.test(url)) {
            return json({ data: [], meta: { can_create: false } });
        }
        if (url.endsWith('/roadmaps')) {
            return json({ data: [], meta: { can_create: false } });
        }
        if (/\/roadmaps\/\d+$/.test(url)) {
            return json({ data: { id: Number(url.split('/').pop()), name: 'Plan A', chosen: false, milestones: [], updated_at: '2026-10-02T10:00:00.000000Z', can: {} } });
        }
        if (url.endsWith('/work-packages')) {
            return json({ data: [], meta: { can_create: false } });
        }
        if (url.endsWith('/stories/01-first')) {
            return json({
                data: { id: 1, slug: '01-first', title: 'First', status: 'done', updated_at: '2026-10-02T10:00:00.000000Z', can: {} },
                requests: [{ id: 6, title: 'A request', status: 'done', user_story_id: 1, updated_at: '2026-10-02T10:00:00.000000Z' }],
            });
        }
        if (/\/submissions\/\d+$/.test(url)) {
            return json({ data: { id: Number(url.split('/').pop()), title: 'A request', status: 'new', updated_at: '2026-10-02T10:00:00.000000Z' } });
        }
        if (url.endsWith('/sprints/s1/work-packages/3')) {
            return json({
                data: { id: 3, sprint_id: 1, position: 1, title: 'Build it', status: 'done', story: null, updated_at: '2026-10-02T10:00:00.000000Z' },
                sprint: { id: 1, slug: 's1', name: 'Sprint one', status: 'in_progress', stories: [], updated_at: '2026-10-02T10:00:00.000000Z', can: {} },
            });
        }
        if (url.endsWith('/sprints/s1')) {
            return json({
                data: { id: 1, slug: 's1', name: 'Sprint one', status: 'in_progress', stories: [{ id: 1, outcome: null }], updated_at: '2026-10-02T10:00:00.000000Z', can: {} },
                stories: [{ id: 1, slug: '01-first', title: 'First', status: 'in_sprint', updated_at: '2026-10-02T10:00:00.000000Z', can: {} }],
                requests: [{ id: 6, title: 'A request', status: 'promoted', user_story_id: 1, updated_at: '2026-10-02T10:00:00.000000Z' }],
            });
        }
        return json({ data: [], meta: {} });
    });
}

// Mount the real route table on a memory router, starting at `path`. Every
// mount is unmounted after its test, so no page keeps listening for live changes.
const mounted = [];
afterEach(() => mounted.splice(0).forEach((wrapper) => wrapper.unmount()));

async function mountAt(path) {
    const router = createRouter({ history: createMemoryHistory(), routes });
    router.push(path);
    await router.isReady();
    const wrapper = mount({ template: '<router-view />' }, { global: { plugins: [router] } });
    mounted.push(wrapper);
    await flushPromises();
    return { wrapper, router };
}

function menuLinks(wrapper) {
    return wrapper.findAll('nav.tabs a');
}

function activeLabels(wrapper) {
    return menuLinks(wrapper)
        .filter((a) => a.attributes('aria-current') === 'page')
        .map((a) => a.text());
}

function projectFetches() {
    return global.fetch.mock.calls.filter(([url]) => url === PROJECT_URL).length;
}

describe('ProjectDetail.vue (the project\'s data)', () => {
    afterEach(() => vi.restoreAllMocks());

    const fetched = (pattern) => global.fetch.mock.calls.filter(([url]) => pattern.test(url)).length;

    it('loads the project\'s data once when it is selected, and moving between its pages fetches nothing more', async () => {
        global.fetch = mockApi();
        const { router } = await mountAt('/projects/kopplr-werkt');

        for (const page of ['requests', 'stories', 'sprints', 'roadmaps', '']) {
            await router.push(`/projects/kopplr-werkt${page ? `/${page}` : ''}`);
            await flushPromises();
        }

        expect(fetched(/\/submissions$/)).toBe(1);
        expect(fetched(/\/stories$/)).toBe(1);
        expect(fetched(/\/sprints$/)).toBe(1);
        expect(fetched(/\/roadmaps$/)).toBe(1);
        expect(fetched(/\/stories\?/)).toBe(0);
    });

    it('loads the running sprint\'s work packages once the sprints are held, so the dashboard follows them', async () => {
        global.fetch = mockApi({ sprints: [
            { id: 1, slug: 's1', name: 'Sprint one', status: 'in_progress', start_date: '2026-09-28', stories: [], updated_at: '2026-10-02T10:00:00.000000Z', can: {} },
            { id: 2, slug: 's2', name: 'Sprint two', status: 'proposed', start_date: '2026-10-05', stories: [], updated_at: '2026-10-02T10:00:00.000000Z', can: {} },
        ] });
        const { router } = await mountAt('/projects/kopplr-werkt');

        expect(fetched(/\/sprints\/s1\/work-packages$/)).toBe(1);
        expect(fetched(/\/sprints\/s2\/work-packages$/)).toBe(0);

        await router.push('/projects/kopplr-werkt/sprints/s1');
        await flushPromises();
        expect(fetched(/\/sprints\/s1\/work-packages$/)).toBe(1);
    });

    it('does not load sprints for a viewer who may not see them', async () => {
        global.fetch = mockApi({ projectOverrides: { role: 'stakeholder', can: { update: false, view_sprints: false, view_roadmaps: false } } });
        await mountAt('/projects/kopplr-werkt');

        expect(fetched(/\/sprints$/)).toBe(0);
        expect(fetched(/\/work-packages$/)).toBe(0);
    });
});

describe('ProjectDetail.vue (project layout)', () => {
    afterEach(() => vi.restoreAllMocks());

    it('links every menu item to its own route under the project slug', async () => {
        global.fetch = mockApi();
        const { wrapper } = await mountAt('/projects/kopplr-werkt');

        expect(menuLinks(wrapper).map((a) => [a.text(), a.attributes('href')])).toEqual([
            ['Dashboard', '/projects/kopplr-werkt'],
            ['Requests', '/projects/kopplr-werkt/requests'],
            ['Stories', '/projects/kopplr-werkt/stories'],
            ['Sprints', '/projects/kopplr-werkt/sprints'],
            ['Roadmaps', '/projects/kopplr-werkt/roadmaps'],
            ['Settings', '/projects/kopplr-werkt/settings'],
        ]);
    });

    it('puts the project menu in the header row, with the name as a hidden heading', async () => {
        global.fetch = mockApi();
        const { wrapper } = await mountAt('/projects/kopplr-werkt/requests');

        expect(wrapper.find('.app-header nav.tabs').exists()).toBe(true);
        expect(wrapper.find('h1').classes()).toContain('visually-hidden');
    });

    it.each([
        ['/projects/kopplr-werkt', 'Dashboard'],
        ['/projects/kopplr-werkt/requests', 'Requests'],
        ['/projects/kopplr-werkt/stories', 'Stories'],
        ['/projects/kopplr-werkt/sprints', 'Sprints'],
        ['/projects/kopplr-werkt/roadmaps', 'Roadmaps'],
        ['/projects/kopplr-werkt/settings', 'Settings'],
        ['/projects/kopplr-werkt/stories/01-first', 'Stories'],
        ['/projects/kopplr-werkt/sprints/s1', 'Sprints'],
    ])('marks exactly one menu item active on %s', async (path, label) => {
        global.fetch = mockApi();
        const { wrapper } = await mountAt(path);

        expect(activeLabels(wrapper)).toEqual([label]);
    });

    it('mounts the matching page for each menu route', async () => {
        global.fetch = mockApi();
        const { wrapper, router } = await mountAt('/projects/kopplr-werkt');

        // The dashboard is its own page of numbers, not the lists.
        const sections = () => wrapper.findAll('[data-section]').map((s) => s.attributes('data-section'));
        expect(sections()).toEqual(['dashboard']);

        // The single-list pages show only their own list.
        await router.push('/projects/kopplr-werkt/requests');
        await flushPromises();
        expect(sections()).toEqual(['submissions']);

        await router.push('/projects/kopplr-werkt/stories');
        await flushPromises();
        expect(sections()).toEqual(['stories']);

        await router.push('/projects/kopplr-werkt/sprints');
        await flushPromises();
        expect(sections()).toEqual(['sprints']);
    });

    it('loads the project once while moving between menu pages', async () => {
        global.fetch = mockApi();
        const { router } = await mountAt('/projects/kopplr-werkt/requests');

        for (const page of ['stories', 'sprints', 'roadmaps', 'settings', '']) {
            await router.push(`/projects/kopplr-werkt/${page}`);
            await flushPromises();
        }

        expect(projectFetches()).toBe(1);
    });

    it('shows no-access and no menu on a child route of a project it cannot see', async () => {
        global.fetch = mockApi({ projectStatus: 404 });
        const { wrapper } = await mountAt('/projects/kopplr-werkt/stories');

        expect(wrapper.text()).toContain("don't have access");
        expect(wrapper.find('nav.tabs').exists()).toBe(false);
        expect(wrapper.findAll('[data-section]')).toHaveLength(0);
    });
});

describe('ProjectDetail.vue menu on a narrow screen', () => {
    afterEach(() => { vi.restoreAllMocks(); delete Element.prototype.scrollIntoView; });

    it('scrolls the active menu item into view, also after moving to another page', async () => {
        const scrolled = [];
        Element.prototype.scrollIntoView = function () { scrolled.push(this.textContent.trim()); };
        global.fetch = mockApi();

        const { router } = await mountAt('/projects/kopplr-werkt/settings');
        expect(scrolled.at(-1)).toBe('Settings');

        await router.push('/projects/kopplr-werkt/sprints');
        await flushPromises();
        expect(scrolled.at(-1)).toBe('Sprints');
    });
});

// The menu follows what the API says the viewer may see (`can`), not role names.
describe('ProjectDetail.vue for a stakeholder', () => {
    afterEach(() => vi.restoreAllMocks());

    const stakeholder = { role: 'stakeholder', can: { update: false, view_sprints: false, view_roadmaps: false } };

    it('leaves Sprints and Roadmaps out of the menu', async () => {
        global.fetch = mockApi({ projectOverrides: stakeholder });
        const { wrapper } = await mountAt('/projects/kopplr-werkt');

        expect(menuLinks(wrapper).map((a) => a.text())).toEqual(['Dashboard', 'Requests', 'Stories', 'Settings']);
    });

    it.each([
        '/projects/kopplr-werkt/sprints',
        '/projects/kopplr-werkt/sprints/s1',
        '/projects/kopplr-werkt/roadmaps',
    ])('sends %s to the project dashboard without loading it', async (path) => {
        global.fetch = mockApi({ projectOverrides: stakeholder });
        const { wrapper, router } = await mountAt(path);

        expect(router.currentRoute.value.fullPath).toBe('/projects/kopplr-werkt');
        expect(wrapper.findAll('[data-section]').map((s) => s.attributes('data-section'))).toEqual(['dashboard']);
        expect(global.fetch.mock.calls.some(([url]) => url.includes('/sprints'))).toBe(false);
    });

    it('keeps Roadmaps for a viewer who may see them but not sprints', async () => {
        global.fetch = mockApi({ projectOverrides: { can: { update: false, view_sprints: false, view_roadmaps: true } } });
        const { wrapper } = await mountAt('/projects/kopplr-werkt');

        expect(menuLinks(wrapper).map((a) => a.text())).toEqual(['Dashboard', 'Requests', 'Stories', 'Roadmaps', 'Settings']);
    });
});

// Live updates: the layout reloads, silently, the project data a pushed change
// touches (live.js), so every page of the project stays current.
describe('ProjectDetail.vue (live updates)', () => {
    let push;
    let reconnect;
    beforeEach(() => {
        startLive(1, {
            createEcho: () => ({
                private: () => {
                    const channel = {
                        listen: (event, handler) => {
                            if (event === '.project.changed') push = handler;
                            return channel;
                        },
                    };
                    return channel;
                },
                connector: { onConnectionChange: (handler) => { reconnect = handler; } },
                socketId: () => null,
                leaveAllChannels: () => {},
                disconnect: () => {},
            }),
        });
    });
    afterEach(() => {
        stopLive();
        vi.restoreAllMocks();
    });

    const fetched = (pattern) => global.fetch.mock.calls.filter(([url]) => pattern.test(url)).length;
    // A notification: one call's changes in a project.
    const change = (overrides) => ({ id: 1, deleted: false, updated_at: '2026-10-02T10:00:00.000000Z', ...overrides });
    const notification = (changes, project = 'kopplr-werkt') => ({ project, messages: ['Something changed'], changes });

    async function pushed(event) {
        global.fetch.mockClear();
        push(event);
        await flushPromises();
    }

    it('reloads the roster it holds when the project changes (a member was added, re-roled or removed)', async () => {
        global.fetch = mockApi();
        await mountAt('/projects/kopplr-werkt/requests');
        const members = useMembersStore();
        members.project = 'kopplr-werkt';
        members.loaded = true;

        await pushed(notification([change({ type: 'project', id: 1, slug: 'kopplr-werkt' })]));

        expect(fetched(/\/members$/)).toBe(1);
        expect(members.loading).toBe(false);
    });

    it('leaves a roster it does not hold alone', async () => {
        global.fetch = mockApi();
        await mountAt('/projects/kopplr-werkt/requests');

        await pushed(notification([change({ type: 'project', id: 1, slug: 'kopplr-werkt' })]));

        expect(fetched(/\/members$/)).toBe(0);
    });

    it('fetches only the request a notification names, and reloads no list', async () => {
        global.fetch = mockApi();
        await mountAt('/projects/kopplr-werkt/requests');

        await pushed(notification([change({ type: 'request', id: 6 })]));

        expect(global.fetch.mock.calls.map(([url]) => url)).toEqual(['/api/projects/kopplr-werkt/submissions/6']);
        expect(useSubmissionsStore().find(6).title).toBe('A request');
    });

    it('fetches the story first; the requests that came with it are not fetched again', async () => {
        global.fetch = mockApi();
        await mountAt('/projects/kopplr-werkt/stories');

        await pushed(notification([
            change({ type: 'story', slug: '01-first' }),
            change({ type: 'request', id: 6 }),
        ]));

        expect(fetched(/\/stories\/01-first$/)).toBe(1);
        expect(fetched(/\/submissions\/6$/)).toBe(0);
        expect(fetched(/\/(stories|submissions)$/)).toBe(0);
        expect(useStoriesStore().findBySlug('01-first').title).toBe('First');
        expect(useSubmissionsStore().find(6).status).toBe('done');
    });

    it('removes what a notification lists as deleted, without a fetch', async () => {
        global.fetch = mockApi();
        await mountAt('/projects/kopplr-werkt/requests');
        const requests = useSubmissionsStore();
        requests.apply({ id: 6, title: 'Six', updated_at: '2026-10-01T10:00:00.000000Z' });
        requests.apply({ id: 7, title: 'Seven', updated_at: '2026-10-01T10:00:00.000000Z' });

        await pushed(notification([change({ type: 'request', id: 6, deleted: true }), change({ type: 'request', id: 7, deleted: true })]));

        expect(requests.find(6)).toBeNull();
        expect(requests.find(7)).toBeNull();
        expect(fetched(/\/submissions/)).toBe(0);
    });

    it('fetches the sprint first; the stories and requests that came with it are not fetched again', async () => {
        global.fetch = mockApi();
        await mountAt('/projects/kopplr-werkt/sprints');

        await pushed(notification([
            change({ type: 'sprint', slug: 's1' }),
            change({ type: 'story', slug: '01-first' }),
            change({ type: 'request', id: 6 }),
        ]));

        expect(fetched(/\/sprints\/s1$/)).toBe(1);
        expect(fetched(/\/stories\/01-first$/)).toBe(0);
        expect(fetched(/\/submissions\/6$/)).toBe(0);
        expect(fetched(/\/(stories|submissions|sprints)$/)).toBe(0);
        expect(useSprintsStore().findBySlug('s1').status).toBe('in_progress');
        expect(useStoriesStore().findBySlug('01-first').status).toBe('in_sprint');
        expect(useSubmissionsStore().find(6).status).toBe('promoted');
    });

    it('fetches a changed work package of a sprint whose work packages are held, and reloads no list', async () => {
        global.fetch = mockApi();
        await mountAt('/projects/kopplr-werkt/sprints');
        await useWorkPackagesStore().load('kopplr-werkt', 's1');

        await pushed(notification([change({ type: 'work_package', id: 3, sprint: 's1' })]));

        expect(fetched(/\/sprints\/s1\/work-packages\/3$/)).toBe(1);
        expect(fetched(/\/(stories|submissions|sprints|work-packages)$/)).toBe(0);
        expect(useWorkPackagesStore().find(3).status).toBe('done');
    });

    it('leaves a work package alone whose sprint was not opened', async () => {
        global.fetch = mockApi();
        await mountAt('/projects/kopplr-werkt/sprints');

        await pushed(notification([change({ type: 'work_package', id: 3, sprint: 'other' })]));

        expect(fetched(/work-packages/)).toBe(0);
    });

    it('leaves sprints alone for a viewer who may not see them', async () => {
        global.fetch = mockApi({ projectOverrides: { can: { view_sprints: false } } });
        await mountAt('/projects/kopplr-werkt/stories');

        await pushed(notification([change({ type: 'story', slug: '01-first' })]));

        expect(fetched(/\/sprints$/)).toBe(0);
    });

    it('fetches the roadmap a roadmap or milestone change names', async () => {
        global.fetch = mockApi();
        await mountAt('/projects/kopplr-werkt/roadmaps');

        await pushed(notification([change({ type: 'milestone', id: 9, roadmap: 4 })]));

        expect(global.fetch.mock.calls.map(([url]) => url)).toEqual(['/api/projects/kopplr-werkt/roadmaps/4']);
        expect(useRoadmapsStore().find(4).name).toBe('Plan A');
    });

    it('ignores a notification for another project', async () => {
        global.fetch = mockApi();
        await mountAt('/projects/kopplr-werkt/requests');

        await pushed(notification([change({ type: 'request' })], 'elsewhere'));

        expect(global.fetch).not.toHaveBeenCalled();
    });

    it('reloads everything once the connection comes back', async () => {
        global.fetch = mockApi();
        await mountAt('/projects/kopplr-werkt/requests');
        reconnect('connected');
        reconnect('disconnected');
        global.fetch.mockClear();

        reconnect('connected');
        await flushPromises();

        expect(fetched(/\/submissions$/)).toBe(1);
        expect(fetched(/\/stories$/)).toBe(1);
        expect(fetched(/\/sprints$/)).toBe(1);
        expect(fetched(/\/roadmaps$/)).toBe(1);
    });
});

describe('ProjectDetail.vue (counter pills)', () => {
    afterEach(() => vi.restoreAllMocks());

    const pill = (wrapper, label) => menuLinks(wrapper).find((a) => a.text().startsWith(label)).find('.badge--count');

    it('counts the changed items on their menu tab, and clears at 0', async () => {
        global.fetch = mockApi();
        const { wrapper } = await mountAt('/projects/kopplr-werkt');
        const live = useLiveEventsStore();

        expect(pill(wrapper, 'Requests').exists()).toBe(false);
        const told = (project, changes) => live.receive({ project, messages: ['x'], changes });
        told('kopplr-werkt', [{ type: 'request', id: 6, deleted: false }, { type: 'request', id: 7, deleted: false }]);
        told('elsewhere', [{ type: 'story', id: 1, slug: 'z', deleted: false }]);
        await flushPromises();

        expect(pill(wrapper, 'Requests').text()).toBe('2');
        expect(pill(wrapper, 'Stories').exists()).toBe(false);
        told('kopplr-werkt', [{ type: 'roadmap', id: 4, deleted: false }]);
        await flushPromises();
        expect(pill(wrapper, 'Roadmaps').text()).toBe('1');

        live.seen('kopplr-werkt', 'request:6');
        live.seen('kopplr-werkt', 'request:7');
        await flushPromises();
        expect(pill(wrapper, 'Requests').exists()).toBe(false);
    });

    it('leaves out a changed story or request the list hides, as it can never be clicked', async () => {
        global.fetch = mockApi();
        const { wrapper } = await mountAt('/projects/kopplr-werkt');
        const live = useLiveEventsStore();
        const stories = useStoriesStore();
        const requests = useSubmissionsStore();
        stories.apply({ id: 51, slug: '51-open', title: 'Open', status: 'in_sprint' });
        stories.apply({ id: 52, slug: '52-accepted', title: 'Accepted', status: 'done' });
        stories.apply({ id: 53, slug: '53-old', title: 'Old', status: 'archived' });
        requests.apply({ id: 61, type: 'bug', title: 'Open', status: 'new', created_at: '2026-11-01T10:00:00.000000Z' });
        requests.apply({ id: 62, type: 'bug', title: 'Declined', status: 'declined', created_at: '2026-11-01T10:00:00.000000Z' });

        live.receive({ project: 'kopplr-werkt', messages: ['x'], changes: [
            { type: 'story', id: 51, slug: '51-open', deleted: false },
            { type: 'story', id: 52, slug: '52-accepted', deleted: false },
            { type: 'story', id: 53, slug: '53-old', deleted: false },
            { type: 'request', id: 61, deleted: false },
            { type: 'request', id: 62, deleted: false },
        ] });
        await flushPromises();

        expect(pill(wrapper, 'Stories').text()).toBe('1');
        expect(pill(wrapper, 'Requests').text()).toBe('1');

        // A story accepted after its change stops counting.
        stories.apply({ id: 51, slug: '51-open', title: 'Open', status: 'done' });
        await flushPromises();
        expect(pill(wrapper, 'Stories').exists()).toBe(false);
    });
});

// An archived project is read only: its pages say so, and whoever may
// reactivate it can do it from there.
describe('ProjectDetail.vue on an archived project', () => {
    afterEach(() => vi.restoreAllMocks());

    const archived = { status: 'archived', can: { update: false, reactivate: true, view_sprints: true, view_roadmaps: true } };
    const notice = (wrapper) => wrapper.find('[data-archived]');

    it('says on every page that the project is archived and read only', async () => {
        global.fetch = mockApi({ projectOverrides: archived });
        const { wrapper, router } = await mountAt('/projects/kopplr-werkt/stories');

        expect(notice(wrapper).text()).toContain('archived and read only');
        await router.push('/projects/kopplr-werkt/settings');
        await flushPromises();
        expect(notice(wrapper).exists()).toBe(true);
    });

    it('says nothing of the kind on an active project', async () => {
        global.fetch = mockApi();
        const { wrapper } = await mountAt('/projects/kopplr-werkt/stories');

        expect(notice(wrapper).exists()).toBe(false);
    });

    it('reactivates it for whoever may', async () => {
        global.fetch = mockApi({ projectOverrides: archived });
        const { wrapper } = await mountAt('/projects/kopplr-werkt');
        document.cookie = 'XSRF-TOKEN=test-token';
        const answer = global.fetch.getMockImplementation();
        global.fetch.mockImplementation(async (url, init = {}) => (init.method === 'PATCH'
            ? json({ data: project({ status: 'active', updated_at: '2026-11-01T10:00:00.000000Z' }) })
            : answer(url, init)));

        const storyLoads = () => global.fetch.mock.calls.filter(([url]) => url.startsWith(`${PROJECT_URL}/stories`)).length;
        const before = storyLoads();
        await notice(wrapper).get('button').trigger('click');
        await flushPromises();

        // Every row's `can` block follows the project's status: the stores reload.
        expect(storyLoads()).toBe(before + 1);
        const patches = global.fetch.mock.calls.filter(([, init]) => init?.method === 'PATCH');
        expect(patches).toHaveLength(1);
        expect(patches[0][0]).toBe(PROJECT_URL);
        expect(JSON.parse(patches[0][1].body)).toEqual({ status: 'active' });
        expect(notice(wrapper).exists()).toBe(false);
    });

    it('offers no reactivation to someone who may not', async () => {
        global.fetch = mockApi({ projectOverrides: { ...archived, can: { ...archived.can, reactivate: false } } });
        const { wrapper } = await mountAt('/projects/kopplr-werkt');

        expect(notice(wrapper).text()).toContain('archived and read only');
        expect(notice(wrapper).find('button').exists()).toBe(false);
    });
});
